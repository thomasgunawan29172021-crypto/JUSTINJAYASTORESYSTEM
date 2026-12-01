<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PayrollEntry extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'base_salary' => 'integer',
            'diligence_pay' => 'integer',
            'overtime_pay' => 'integer',
            'incentive_pay' => 'integer',
            'off_days' => 'integer',
            'off_deduction_rate' => 'integer',
            'other_deductions' => 'array',
            'debt_deduction' => 'integer',
            'routine_installment' => 'integer',
            'is_included' => 'boolean',
        ];
    }

    public function payrollPeriod(): BelongsTo
    {
        return $this->belongsTo(PayrollPeriod::class);
    }

    public function payrollEmployee(): BelongsTo
    {
        return $this->belongsTo(PayrollEmployee::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class)->withTrashed();
    }
}
