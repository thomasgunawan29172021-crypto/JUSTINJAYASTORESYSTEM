<?php

namespace App\Services;

use App\Models\PayrollEntry;
use App\Models\PayrollPeriod;

class PayrollCalculator
{
    public function calculate(PayrollEntry $entry, PayrollPeriod $period): array
    {
        $entry->loadMissing('payrollEmployee.debts', 'payrollEmployee.debtPayments');
        $employee = $entry->payrollEmployee;

        $rate = $entry->off_deduction_rate > 0
            ? $entry->off_deduction_rate
            : $period->default_off_deduction;
        $excessOff = max(0, $entry->off_days - $period->free_off_days);
        $offDeduction = $excessOff * $rate;
        $diligenceReceived = $period->forfeit_diligence && $excessOff > 0
            ? 0
            : $entry->diligence_pay;

        $otherDeductions = collect($entry->other_deductions ?? [])
            ->sum(fn ($item) => max(0, (int) ($item['amount'] ?? 0)));

        $totalDebt = $employee?->debts->sum('amount') ?? 0;
        $paidBefore = $employee?->debtPayments
            ->reject(fn ($payment) => (int) $payment->payroll_period_id === (int) $period->id)
            ->sum('amount') ?? 0;
        $debtBefore = max(0, $totalDebt - $paidBefore);
        $debtDeduction = min($entry->debt_deduction, $debtBefore);

        $gross = $entry->base_salary + $diligenceReceived + $entry->overtime_pay + $entry->incentive_pay;
        $payable = $gross - $offDeduction;
        $net = $payable - $otherDeductions - $debtDeduction;

        return [
            'off_excess' => $excessOff,
            'off_rate' => $rate,
            'off_deduction' => $offDeduction,
            'diligence_received' => $diligenceReceived,
            'diligence_forfeited' => $diligenceReceived !== $entry->diligence_pay,
            'other_deductions' => $otherDeductions,
            'total_debt' => $totalDebt,
            'paid_before' => $paidBefore,
            'debt_before' => $debtBefore,
            'debt_deduction' => $debtDeduction,
            'debt_after' => max(0, $debtBefore - $debtDeduction),
            'gross' => $gross,
            'payable' => $payable,
            'net' => $net,
        ];
    }
}
