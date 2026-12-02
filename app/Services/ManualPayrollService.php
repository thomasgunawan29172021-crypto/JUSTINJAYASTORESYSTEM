<?php

namespace App\Services;

use App\Models\PayrollDebtPayment;
use App\Models\PayrollEmployee;
use App\Models\PayrollEntry;
use App\Models\PayrollPeriod;
use App\Models\PayrollSetting;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class ManualPayrollService
{
    public function __construct(
        private PayrollAuditService $audit,
        private PayrollCalculator $calculator,
    ) {}

    public function settings(User $actor): PayrollSetting
    {
        return PayrollSetting::firstOrCreate([], [
            'store_name' => 'Justin Jaya Store',
            'free_off_days' => 4,
            'default_off_deduction' => 100000,
            'forfeit_diligence' => true,
            'paper_size' => 'a4',
            'current_period' => now()->format('Y-m'),
            'updated_by' => $actor->id,
        ]);
    }

    public function period(string $period, User $actor): PayrollPeriod
    {
        $settings = $this->settings($actor);

        return PayrollPeriod::firstOrCreate(['period' => $period], [
            'store_name' => $settings->store_name,
            'free_off_days' => $settings->free_off_days,
            'default_off_deduction' => $settings->default_off_deduction,
            'forfeit_diligence' => $settings->forfeit_diligence,
            'paper_size' => $settings->paper_size,
            'created_by' => $actor->id,
            'updated_by' => $actor->id,
        ]);
    }

    public function enroll(User $user, User $actor): PayrollEmployee
    {
        $employee = PayrollEmployee::where('user_id', $user->id)->first();
        if (! $employee) {
            $employee = PayrollEmployee::create([
                'user_id' => $user->id,
                'account_uuid' => $user->payroll_uuid,
                'display_name' => $user->name,
                'is_enrolled' => true,
                'diligence_pay' => 0,
                'custom_off_deduction' => 0,
                'routine_installment' => 0,
                'recurring_deductions' => [],
                'created_by' => $actor->id,
                'updated_by' => $actor->id,
            ]);
            $event = 'employee.enrolled';
        } else {
            $before = $employee->toArray();
            $employee->update([
                'account_uuid' => $user->payroll_uuid,
                'is_enrolled' => true,
                'updated_by' => $actor->id,
            ]);
            $event = 'employee.reenrolled';
            $this->audit->record($actor, $event, null, $employee, $before, $employee->fresh()->toArray());
        }

        if ($event === 'employee.enrolled') {
            $this->audit->record($actor, $event, null, $employee, null, $employee->toArray());
        }

        return $employee;
    }

    public function ensureEntry(PayrollEmployee $employee, PayrollPeriod $period, User $actor): PayrollEntry
    {
        $user = $employee->user;

        $entry = PayrollEntry::firstOrCreate([
            'payroll_period_id' => $period->id,
            'payroll_employee_id' => $employee->id,
        ], [
            'user_id' => $user?->id,
            'account_uuid' => $employee->account_uuid,
            'account_name' => $user?->name ?? $employee->display_name,
            'payroll_name' => $employee->display_name,
            'base_salary' => $user?->base_salary ?? 0,
            'diligence_pay' => $employee->diligence_pay ?? 0,
            'off_deduction_rate' => $employee->custom_off_deduction ?? 0,
            'other_deductions' => $employee->recurring_deductions ?? [],
            'routine_installment' => $employee->routine_installment ?? 0,
            'debt_deduction' => $this->suggestedDebtDeduction($employee, $employee->routine_installment ?? 0),
            'is_included' => true,
            'updated_by' => $actor->id,
        ]);

        if ($user && $period->period === PayrollSetting::query()->value('current_period')) {
            $this->syncEntryIdentity($entry, $user, $actor);
        }

        if (! $entry->is_included) {
            $entry->update(['is_included' => true, 'updated_by' => $actor->id]);
        }

        return $entry;
    }

    public function syncEntryIdentity(
        PayrollEntry $entry,
        User $user,
        User $actor,
        ?string $previousAccountName = null,
    ): bool {
        $entry->loadMissing(['payrollPeriod', 'payrollEmployee']);
        $employee = $entry->payrollEmployee;
        $oldAccountName = $entry->account_name;
        $defaultNames = collect([$oldAccountName, $previousAccountName])
            ->filter(fn ($name) => filled($name))
            ->unique()
            ->all();

        $entryUpdates = array_filter([
            'user_id' => (int) $entry->user_id !== (int) $user->id ? $user->id : null,
            'account_uuid' => $entry->account_uuid !== $user->payroll_uuid ? $user->payroll_uuid : null,
            'account_name' => $oldAccountName !== $user->name ? $user->name : null,
            'payroll_name' => in_array($entry->payroll_name, $defaultNames, true)
                && $entry->payroll_name !== $user->name ? $user->name : null,
        ], fn ($value) => $value !== null);

        $employeeUpdates = [];
        if ($employee) {
            if ($employee->account_uuid !== $user->payroll_uuid) {
                $employeeUpdates['account_uuid'] = $user->payroll_uuid;
            }
            if (in_array($employee->display_name, $defaultNames, true)
                && $employee->display_name !== $user->name) {
                $employeeUpdates['display_name'] = $user->name;
            }
        }

        if ($entryUpdates === [] && $employeeUpdates === []) {
            return false;
        }

        $before = [
            'entry' => $entry->toArray(),
            'profile' => $employee?->toArray(),
        ];

        DB::transaction(function () use ($entry, $employee, $entryUpdates, $employeeUpdates, $actor) {
            if ($employee && $employeeUpdates !== []) {
                $employee->update($employeeUpdates + ['updated_by' => $actor->id]);
            }
            if ($entryUpdates !== []) {
                $entry->update($entryUpdates + ['updated_by' => $actor->id]);
            }
            $entry->payrollPeriod->update([
                'is_dirty' => true,
                'updated_by' => $actor->id,
            ]);
        });

        $this->audit->record(
            $actor,
            'entry.account_identity_synced',
            $entry->payrollPeriod->period,
            $employee,
            $before,
            [
                'entry' => $entry->fresh()->toArray(),
                'profile' => $employee?->fresh()->toArray(),
            ],
            ['source' => $previousAccountName !== null ? 'user_management' : 'payroll_self_heal'],
            PayrollEntry::class,
            $entry->id,
        );

        return true;
    }

    public function markDirty(PayrollPeriod $period, User $actor): void
    {
        $period->update(['is_dirty' => true, 'updated_by' => $actor->id]);
    }

    public function syncPayment(PayrollEntry $entry, User $actor): void
    {
        $period = $entry->payrollPeriod;
        $amount = $this->calculator->calculate($entry, $period)['debt_deduction'];
        $query = PayrollDebtPayment::where('payroll_employee_id', $entry->payroll_employee_id)
            ->where('payroll_period_id', $period->id)
            ->where('source', 'payroll');

        if ($amount <= 0) {
            $query->delete();

            return;
        }

        PayrollDebtPayment::updateOrCreate([
            'payroll_employee_id' => $entry->payroll_employee_id,
            'payroll_period_id' => $period->id,
            'source' => 'payroll',
        ], [
            'payment_date' => now()->toDateString(),
            'period' => $period->period,
            'amount' => $amount,
            'description' => 'Potongan payroll '.$period->period,
            'created_by' => $actor->id,
        ]);
    }

    public function nextPeriod(string $period): string
    {
        return Carbon::createFromFormat('Y-m', $period)->addMonth()->format('Y-m');
    }

    public function suggestedDebtDeduction(PayrollEmployee $employee, int $routine): int
    {
        if ($routine <= 0) {
            return 0;
        }

        $remaining = max(0, $employee->debts()->sum('amount') - $employee->debtPayments()->sum('amount'));

        return min($routine, $remaining);
    }
}
