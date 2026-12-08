<?php

namespace App\Services;

use App\Models\PayrollAudit;
use App\Models\PayrollBackup;
use App\Models\PayrollDebtPayment;
use App\Models\PayrollEmployee;
use App\Models\PayrollPeriod;
use App\Models\PayrollPublication;
use App\Models\PayrollPublicationNotification;
use App\Models\PayrollSetting;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class PayrollBackupService
{
    public function __construct(
        private PayrollCalculator $calculator,
        private PayrollAuditService $audit,
        private ManualPayrollService $payroll,
        private PayrollPublicationService $publications,
    ) {}

    public function snapshot(PayrollPeriod $period): array
    {
        $period->load(['entries.payrollEmployee.user', 'entries.payrollEmployee.debts', 'entries.payrollEmployee.debtPayments']);

        $employees = $period->entries
            ->where('is_included', true)
            ->map(function ($entry) use ($period) {
                $profile = $entry->payrollEmployee;
                $user = $profile?->user;

                return [
                    'user_id' => $entry->user_id,
                    'account_uuid' => $entry->account_uuid,
                    'account_name' => $entry->account_name,
                    'account_email' => $user?->email,
                    'account_phone' => $user?->phone,
                    'payroll_name' => $entry->payroll_name,
                    'entry' => [
                        'notes' => $entry->notes,
                        'base_salary' => $entry->base_salary,
                        'diligence_pay' => $entry->diligence_pay,
                        'overtime_pay' => $entry->overtime_pay,
                        'incentive_pay' => $entry->incentive_pay,
                        'off_days' => $entry->off_days,
                        'off_deduction_rate' => $entry->off_deduction_rate,
                        'other_deductions' => $entry->other_deductions ?? [],
                        'debt_deduction' => $entry->debt_deduction,
                        'routine_installment' => $entry->routine_installment,
                        'is_included' => true,
                    ],
                    'profile' => [
                        'is_enrolled' => $profile?->is_enrolled ?? false,
                        'diligence_pay' => $profile?->diligence_pay ?? $entry->diligence_pay,
                        'custom_off_deduction' => $profile?->custom_off_deduction ?? $entry->off_deduction_rate,
                        'routine_installment' => $profile?->routine_installment ?? $entry->routine_installment,
                        'recurring_deductions' => $profile?->recurring_deductions ?? $entry->other_deductions ?? [],
                    ],
                    'debts' => $profile?->debts->map(fn ($debt) => [
                        'date' => $debt->debt_date?->toDateString(),
                        'amount' => $debt->amount,
                        'description' => $debt->description,
                    ])->values()->all() ?? [],
                    'debt_payments' => $profile?->debtPayments->map(fn ($payment) => [
                        'date' => $payment->payment_date?->toDateString(),
                        'period' => $payment->period,
                        'amount' => $payment->amount,
                        'source' => $payment->source,
                        'description' => $payment->description,
                    ])->values()->all() ?? [],
                    'calculation' => $this->calculator->calculate($entry, $period),
                ];
            })->values()->all();

        return [
            'format' => 'justin-jaya-payroll-backup',
            'version' => 1,
            'exported_at' => now()->toIso8601String(),
            'period' => $period->period,
            'settings' => [
                'store_name' => $period->store_name,
                'free_off_days' => $period->free_off_days,
                'default_off_deduction' => $period->default_off_deduction,
                'forfeit_diligence' => $period->forfeit_diligence,
                'paper_size' => $period->paper_size,
            ],
            'employees' => $employees,
        ];
    }

    public function createBackup(
        PayrollPeriod $period,
        User $actor,
        string $kind,
        ?string $note = null,
        bool $markClean = true,
    ): PayrollBackup {
        $revision = ((int) PayrollBackup::where('period', $period->period)->max('revision')) + 1;
        $payload = $this->snapshot($period);
        $editors = PayrollAudit::query()
            ->where('period', $period->period)
            ->when($period->last_backup_at, fn ($query) => $query->where('created_at', '>', $period->last_backup_at))
            ->orderBy('created_at')
            ->get(['actor_id', 'actor_name'])
            ->unique(fn ($item) => $item->actor_id.'|'.$item->actor_name)
            ->map(fn ($item) => ['id' => $item->actor_id, 'name' => $item->actor_name])
            ->values()->all();
        if (! collect($editors)->contains('id', $actor->id)) {
            $editors[] = ['id' => $actor->id, 'name' => $actor->name];
        }

        $month = Carbon::createFromFormat('Y-m', $period->period)->locale('id')->translatedFormat('F Y');
        $kindLabel = match ($kind) {
            'pre_restore' => 'Sebelum Restore',
            'revision' => 'Revisi',
            default => 'Bulanan',
        };
        $json = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);

        $backup = PayrollBackup::create([
            'uuid' => (string) Str::uuid(),
            'period' => $period->period,
            'revision' => $revision,
            'kind' => $kind,
            'label' => "{$month} · Revisi {$revision} · {$kindLabel}",
            'payload' => $payload,
            'checksum' => hash('sha256', $json),
            'editors' => $editors,
            'created_by' => $actor->id,
            'creator_name' => $actor->name,
            'note' => $note,
            'created_at' => now(),
        ]);

        if ($markClean) {
            $period->update([
                'is_dirty' => false,
                'last_backup_revision' => $revision,
                'last_backup_at' => now(),
            ]);
        }

        $this->audit->record($actor, 'backup.created', $period->period, null, null, [
            'backup_uuid' => $backup->uuid,
            'revision' => $revision,
            'kind' => $kind,
        ], ['note' => $note], PayrollBackup::class, $backup->id);

        return $backup;
    }

    /** @return array{backups: array<int, PayrollBackup>, next_period: string} */
    public function finish(PayrollPeriod $current, User $actor): array
    {
        return DB::transaction(function () use ($current, $actor) {
            $settings = PayrollSetting::query()->lockForUpdate()->firstOrFail();
            $current = PayrollPeriod::lockForUpdate()->findOrFail($current->id);
            abort_unless($settings->current_period === $current->period && ! $current->finished_at, 422, 'Periode aktif sudah berubah. Muat ulang halaman payroll.');
            $current->load('entries.payrollEmployee');
            foreach ($current->entries->where('is_included', true) as $entry) {
                if ($entry->payroll_employee_id) {
                    $this->payroll->syncPayment($entry, $actor);
                }
            }

            $dirtyPeriods = PayrollPeriod::where('is_dirty', true)
                ->where('id', '!=', $current->id)
                ->orderBy('period')
                ->get();
            $backups = [];
            foreach ($dirtyPeriods as $dirty) {
                $backups[] = $this->createBackup(
                    $dirty,
                    $actor,
                    $dirty->last_backup_revision > 0 ? 'revision' : 'monthly',
                    "Disertakan saat selesai gajian {$current->period}",
                );
            }
            $backups[] = $this->createBackup(
                $current,
                $actor,
                $current->last_backup_revision > 0 ? 'revision' : 'monthly',
                'Selesai gajian oleh '.$actor->name,
            );

            $current->update(['finished_at' => now(), 'finished_by' => $actor->id]);
            $publications = $this->publications->publishPeriod($current->fresh(), $actor);
            $nextPeriodValue = $this->payroll->nextPeriod($current->period);
            $next = $this->payroll->period($nextPeriodValue, $actor);

            PayrollEmployee::query()
                ->where('is_enrolled', true)
                ->whereHas('user', fn ($query) => $query->where('is_active', true)->whereNull('deleted_at'))
                ->with('user')
                ->each(fn ($employee) => $this->payroll->ensureEntry($employee, $next, $actor));

            PayrollSetting::query()->update([
                'current_period' => $nextPeriodValue,
                'updated_by' => $actor->id,
                'updated_at' => now(),
            ]);

            $this->audit->record($actor, 'payroll.finished', $current->period, null, null, [
                'next_period' => $nextPeriodValue,
                'backup_uuids' => collect($backups)->pluck('uuid')->all(),
            ], [
                'backup_count' => count($backups),
                'published_payslips' => $publications->count(),
            ], PayrollPeriod::class, $current->id);

            return ['backups' => $backups, 'next_period' => $nextPeriodValue];
        });
    }

    public function reopen(PayrollPeriod $period, User $actor, string $reason): void
    {
        abort_unless($actor->isCeo(), 403);
        DB::transaction(function () use ($period, $actor, $reason) {
            $settings = PayrollSetting::query()->lockForUpdate()->firstOrFail();
            $period = PayrollPeriod::query()->lockForUpdate()->findOrFail($period->id);
            $latest = PayrollPeriod::whereNotNull('finished_at')->orderByDesc('period')->first();
            abort_unless($period->finished_at && $latest?->id === $period->id, 422, 'Hanya finalisasi periode terbaru yang dapat dibatalkan.');

            $publications = PayrollPublication::where('payroll_period_id', $period->id)->get();
            $payments = PayrollDebtPayment::where('payroll_period_id', $period->id)->where('source', 'payroll')->get();
            $before = [
                'current_period' => $settings->current_period,
                'finished_at' => $period->finished_at->toIso8601String(),
            ];
            PayrollPublication::whereIn('id', $publications->modelKeys())->update(['revoked_at' => now()]);
            PayrollPublicationNotification::whereIn('payroll_publication_id', $publications->modelKeys())
                ->whereNull('read_at')->update(['read_at' => now(), 'updated_at' => now()]);
            PayrollDebtPayment::whereIn('id', $payments->modelKeys())->delete();
            $period->update(['finished_at' => null, 'finished_by' => null, 'is_dirty' => true, 'updated_by' => $actor->id]);
            $settings->update($period->only(['store_name', 'free_off_days', 'default_off_deduction', 'forfeit_diligence', 'paper_size']) + [
                'current_period' => $period->period, 'updated_by' => $actor->id,
            ]);
            $this->audit->record($actor, 'payroll.reopened', $period->period, null, $before, [
                'current_period' => $period->period,
                'finished_at' => null,
                'reason' => $reason,
            ], [
                'reason' => $reason,
                'withdrawn_publications' => $publications->toArray(),
                'reversed_debt_payments' => $payments->toArray(),
            ], PayrollPeriod::class, $period->id);
        });
    }
}
