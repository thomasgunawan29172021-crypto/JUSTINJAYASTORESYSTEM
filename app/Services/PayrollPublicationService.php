<?php

namespace App\Services;

use App\Models\PayrollEntry;
use App\Models\PayrollPeriod;
use App\Models\PayrollPublication;
use App\Models\PayrollPublicationNotification;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class PayrollPublicationService
{
    public function __construct(
        private PayrollCalculator $calculator,
        private PayrollAuditService $audit,
    ) {}

    /** @return Collection<int, PayrollPublication> */
    public function publishPeriod(PayrollPeriod $period, User $actor): Collection
    {
        $entries = PayrollEntry::query()
            ->where('payroll_period_id', $period->id)
            ->where('is_included', true)
            ->with(['payrollEmployee.debts', 'payrollEmployee.debtPayments'])
            ->get();

        return $entries->map(fn (PayrollEntry $entry) => $this->publishEntry($entry, $actor, false));
    }

    public function publishEntry(PayrollEntry $entry, User $actor, bool $revision = true): PayrollPublication
    {
        return DB::transaction(function () use ($entry, $actor, $revision) {
            $period = PayrollPeriod::query()->lockForUpdate()->findOrFail($entry->payroll_period_id);
            abort_unless($period->finished_at, 422, 'Periode belum final. Gunakan Selesai Gajian untuk menerbitkan slip.');
            $entry->setRelation('payrollPeriod', $period);

            return $this->publishLockedEntry($entry, $actor, $revision);
        });
    }

    private function publishLockedEntry(PayrollEntry $entry, User $actor, bool $revision): PayrollPublication
    {
        $entry->loadMissing(['payrollPeriod', 'payrollEmployee.debts', 'payrollEmployee.debtPayments']);
        $period = $entry->payrollPeriod;
        $employee = $entry->payrollEmployee;
        abort_unless($entry->account_uuid, 422, 'Akun payroll belum memiliki UUID yang dapat ditautkan.');
        $publication = PayrollPublication::where('period', $period->period)
            ->where('account_uuid', $entry->account_uuid)
            ->first();
        $before = $publication?->toArray();
        $nextRevision = $publication ? $publication->revision + 1 : 1;
        $payload = $this->payload($entry, $period);

        $publication ??= new PayrollPublication;
        $publication->fill([
            'payroll_period_id' => $period->id,
            'payroll_entry_id' => $entry->id,
            'payroll_employee_id' => $employee?->id,
            'user_id' => $entry->user_id,
            'account_uuid' => $entry->account_uuid,
            'period' => $period->period,
            'employee_name' => $entry->payroll_name,
            'payload' => $payload,
            'revision' => $nextRevision,
            'published_at' => now(),
            'revoked_at' => null,
            'published_by' => $actor->id,
        ])->save();

        if ($entry->user_id) {
            PayrollPublicationNotification::where('payroll_publication_id', $publication->id)
                ->where('user_id', $entry->user_id)
                ->whereNull('read_at')
                ->update(['read_at' => now(), 'updated_at' => now()]);
            PayrollPublicationNotification::firstOrCreate([
                'payroll_publication_id' => $publication->id,
                'user_id' => $entry->user_id,
                'revision' => $nextRevision,
            ], [
                'period' => $period->period,
            ]);
        }

        $this->audit->record(
            $actor,
            $revision ? 'payslip.revision_published' : 'payslip.published',
            $period->period,
            $employee,
            $before,
            $publication->fresh()->toArray(),
            ['revision' => $nextRevision],
            PayrollPublication::class,
            $publication->id,
        );

        return $publication->fresh();
    }

    private function payload(PayrollEntry $entry, PayrollPeriod $period): array
    {
        return [
            'store_name' => $period->store_name,
            'period' => $period->period,
            'employee' => [
                'payroll_name' => $entry->payroll_name,
                'account_name' => $entry->account_name,
            ],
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
            ],
            'calculation' => $this->calculator->calculate($entry, $period),
        ];
    }
}
