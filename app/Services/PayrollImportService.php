<?php

namespace App\Services;

use App\Models\PayrollDebt;
use App\Models\PayrollDebtPayment;
use App\Models\PayrollEntry;
use App\Models\PayrollPeriod;
use App\Models\PayrollSetting;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PayrollImportService
{
    public function __construct(
        private ManualPayrollService $payroll,
        private PayrollBackupService $backups,
        private PayrollAuditService $audit,
    ) {}

    public function normalize(array $source): array
    {
        if (($source['format'] ?? null) === 'justin-jaya-payroll-backup' && isset($source['employees'])) {
            return $source;
        }

        if (! isset($source['karyawan']) || ! is_array($source['karyawan'])) {
            throw ValidationException::withMessages(['file' => 'Format JSON tidak dikenali sebagai backup payroll.']);
        }

        return [
            'format' => 'justin-jaya-payroll-backup',
            'version' => 1,
            'period' => $source['periode'] ?? now()->format('Y-m'),
            'settings' => [
                'store_name' => $source['namaToko'] ?? 'Justin Jaya Store',
                'free_off_days' => (int) ($source['jatahOff'] ?? 4),
                'default_off_deduction' => (int) ($source['potonganPerOff'] ?? 100000),
                'forfeit_diligence' => ($source['kerajinanHangus'] ?? true) !== false,
                'paper_size' => $source['ukuranKertas'] ?? 'a4',
            ],
            'employees' => collect($source['karyawan'])->map(fn ($item) => [
                'user_id' => $item['user_id'] ?? null,
                'account_uuid' => $item['account_uuid'] ?? null,
                'account_name' => $item['nama'] ?? 'Tanpa nama',
                'account_email' => $item['email'] ?? null,
                'account_phone' => $item['phone'] ?? null,
                'payroll_name' => $item['nama'] ?? 'Tanpa nama',
                'entry' => [
                    'base_salary' => (int) ($item['gajiPokok'] ?? 0),
                    'diligence_pay' => (int) ($item['kerajinan'] ?? 0),
                    'overtime_pay' => (int) ($item['lembur'] ?? 0),
                    'incentive_pay' => (int) ($item['insentif'] ?? 0),
                    'off_days' => (int) ($item['offDay'] ?? 0),
                    'off_deduction_rate' => (int) ($item['tarifOff'] ?? 0),
                    'other_deductions' => collect($item['potonganLain'] ?? [])->map(fn ($deduction) => [
                        'label' => $deduction['ket'] ?? 'Potongan lain',
                        'amount' => (int) ($deduction['jumlah'] ?? 0),
                    ])->values()->all(),
                    'debt_deduction' => (int) ($item['potongKasbon'] ?? 0),
                    'routine_installment' => (int) ($item['cicilanRutin'] ?? 0),
                ],
                'profile' => [
                    'is_enrolled' => true,
                    'diligence_pay' => (int) ($item['kerajinan'] ?? 0),
                    'custom_off_deduction' => (int) ($item['tarifOff'] ?? 0),
                    'routine_installment' => (int) ($item['cicilanRutin'] ?? 0),
                    'recurring_deductions' => collect($item['potonganLain'] ?? [])->map(fn ($deduction) => [
                        'label' => $deduction['ket'] ?? 'Potongan lain',
                        'amount' => (int) ($deduction['jumlah'] ?? 0),
                    ])->values()->all(),
                ],
                'debts' => collect($item['utang'] ?? [])->map(fn ($debt) => [
                    'date' => $debt['tanggal'] ?? null,
                    'amount' => (int) ($debt['jumlah'] ?? 0),
                    'description' => $debt['ket'] ?? null,
                ])->values()->all(),
                'debt_payments' => collect($item['cicilan'] ?? [])->map(fn ($payment) => [
                    'date' => $payment['tanggal'] ?? null,
                    'period' => $payment['periode'] ?? null,
                    'amount' => (int) ($payment['jumlah'] ?? 0),
                    'source' => 'manual',
                    'description' => 'Riwayat impor',
                ])->values()->all(),
            ])->values()->all(),
        ];
    }

    /** @param array<int, int|string> $mapping */
    public function apply(array $payload, array $mapping, string $targetPeriod, User $actor): PayrollPeriod
    {
        return DB::transaction(function () use ($payload, $mapping, $targetPeriod, $actor) {
            $period = $this->payroll->period($targetPeriod, $actor);
            if ($period->entries()->exists()) {
                $this->backups->createBackup(
                    $period,
                    $actor,
                    'pre_restore',
                    'Backup otomatis sebelum seluruh periode diganti melalui impor/restore.',
                    false,
                );
            }

            $period->entries()->delete();
            $settings = $payload['settings'] ?? [];
            $period->update([
                'store_name' => $settings['store_name'] ?? $period->store_name,
                'free_off_days' => max(0, (int) ($settings['free_off_days'] ?? $period->free_off_days)),
                'default_off_deduction' => max(0, (int) ($settings['default_off_deduction'] ?? $period->default_off_deduction)),
                'forfeit_diligence' => ($settings['forfeit_diligence'] ?? $period->forfeit_diligence) !== false,
                'paper_size' => in_array($settings['paper_size'] ?? '', ['a4', 'nota'], true) ? $settings['paper_size'] : 'a4',
                'is_dirty' => true,
                'updated_by' => $actor->id,
            ]);

            $usedUsers = [];
            foreach ($payload['employees'] as $index => $source) {
                $userId = (int) ($mapping[$index] ?? 0);
                if ($userId <= 0) {
                    continue; // Tetap aman di backup sumber/JSON; tidak masuk data kerja tanpa akun aktif.
                }
                if (in_array($userId, $usedUsers, true)) {
                    throw ValidationException::withMessages(['mapping' => 'Satu akun tidak boleh dipakai untuk dua karyawan impor.']);
                }
                $usedUsers[] = $userId;
                $user = User::where('is_active', true)->findOrFail($userId);
                $employee = $this->payroll->enroll($user, $actor);
                $beforeImport = [
                    'base_salary' => (int) $user->base_salary,
                    'profile' => $employee->toArray(),
                ];
                $entryData = $source['entry'] ?? [];
                $profileData = $source['profile'] ?? [];
                $payrollName = trim((string) ($source['payroll_name'] ?? $source['account_name'] ?? $user->name)) ?: $user->name;

                $employee->update([
                    'account_uuid' => $user->payroll_uuid,
                    'display_name' => $payrollName,
                    'is_enrolled' => true,
                    'diligence_pay' => max(0, (int) ($profileData['diligence_pay'] ?? $entryData['diligence_pay'] ?? 0)),
                    'custom_off_deduction' => max(0, (int) ($profileData['custom_off_deduction'] ?? $entryData['off_deduction_rate'] ?? 0)),
                    'routine_installment' => max(0, (int) ($profileData['routine_installment'] ?? $entryData['routine_installment'] ?? 0)),
                    'recurring_deductions' => $this->cleanDeductions($profileData['recurring_deductions'] ?? $entryData['other_deductions'] ?? []),
                    'updated_by' => $actor->id,
                ]);

                $baseSalary = max(0, (int) ($entryData['base_salary'] ?? 0));
                $user->update(['base_salary' => $baseSalary]);
                $employee->debts()->delete();
                $employee->debtPayments()->delete();
                foreach ($source['debts'] ?? [] as $debt) {
                    if ((int) ($debt['amount'] ?? 0) <= 0) {
                        continue;
                    }
                    PayrollDebt::create([
                        'payroll_employee_id' => $employee->id,
                        'debt_date' => ($debt['date'] ?? null) ?: null,
                        'amount' => (int) $debt['amount'],
                        'description' => $debt['description'] ?? null,
                        'created_by' => $actor->id,
                    ]);
                }
                foreach ($source['debt_payments'] ?? [] as $payment) {
                    if ((int) ($payment['amount'] ?? 0) <= 0) {
                        continue;
                    }
                    PayrollDebtPayment::create([
                        'payroll_employee_id' => $employee->id,
                        'payment_date' => ($payment['date'] ?? null) ?: null,
                        'period' => ($payment['period'] ?? null) ?: null,
                        'amount' => (int) $payment['amount'],
                        'source' => 'manual',
                        'description' => $payment['description'] ?? 'Riwayat impor',
                        'created_by' => $actor->id,
                    ]);
                }

                $entry = PayrollEntry::create([
                    'payroll_period_id' => $period->id,
                    'payroll_employee_id' => $employee->id,
                    'user_id' => $user->id,
                    'account_uuid' => $user->payroll_uuid,
                    'account_name' => $user->name,
                    'payroll_name' => $payrollName,
                    'notes' => is_string($entryData['notes'] ?? null) ? $entryData['notes'] : null,
                    'base_salary' => $baseSalary,
                    'diligence_pay' => max(0, (int) ($entryData['diligence_pay'] ?? 0)),
                    'overtime_pay' => max(0, (int) ($entryData['overtime_pay'] ?? 0)),
                    'incentive_pay' => max(0, (int) ($entryData['incentive_pay'] ?? 0)),
                    'off_days' => max(0, (int) ($entryData['off_days'] ?? 0)),
                    'off_deduction_rate' => max(0, (int) ($entryData['off_deduction_rate'] ?? 0)),
                    'other_deductions' => $this->cleanDeductions($entryData['other_deductions'] ?? []),
                    'debt_deduction' => max(0, (int) ($entryData['debt_deduction'] ?? 0)),
                    'routine_installment' => max(0, (int) ($entryData['routine_installment'] ?? 0)),
                    'is_included' => ($entryData['is_included'] ?? true) !== false,
                    'updated_by' => $actor->id,
                ]);

                $this->audit->record($actor, 'employee.imported', $targetPeriod, $employee, $beforeImport, [
                    'base_salary' => $baseSalary,
                    'profile' => $employee->fresh()->toArray(),
                    'entry' => $entry->toArray(),
                ], ['source_index' => $index], PayrollEntry::class, $entry->id);
            }

            $global = PayrollSetting::first();
            if ($global && $global->current_period === $targetPeriod) {
                $global->update([
                    'store_name' => $period->store_name,
                    'free_off_days' => $period->free_off_days,
                    'default_off_deduction' => $period->default_off_deduction,
                    'forfeit_diligence' => $period->forfeit_diligence,
                    'paper_size' => $period->paper_size,
                    'updated_by' => $actor->id,
                ]);
            }

            $this->audit->record($actor, 'period.imported', $targetPeriod, null, null, [
                'source_period' => $payload['period'] ?? null,
                'mapped_employees' => count($usedUsers),
                'total_source_employees' => count($payload['employees'] ?? []),
            ], ['replace_entire_period' => true], PayrollPeriod::class, $period->id);

            return $period;
        });
    }

    private function cleanDeductions(array $items): array
    {
        return collect($items)->map(fn ($item) => [
            'label' => mb_substr(trim((string) ($item['label'] ?? $item['ket'] ?? 'Potongan lain')), 0, 100),
            'amount' => max(0, (int) ($item['amount'] ?? $item['jumlah'] ?? 0)),
        ])->filter(fn ($item) => $item['label'] !== '' || $item['amount'] > 0)->values()->all();
    }
}
