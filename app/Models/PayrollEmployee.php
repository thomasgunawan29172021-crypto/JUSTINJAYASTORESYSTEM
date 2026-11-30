<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PayrollEmployee extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'is_enrolled' => 'boolean',
            'diligence_pay' => 'integer',
            'custom_off_deduction' => 'integer',
            'routine_installment' => 'integer',
            'recurring_deductions' => 'array',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class)->withTrashed();
    }

    public function entries(): HasMany
    {
        return $this->hasMany(PayrollEntry::class);
    }

    public function debts(): HasMany
    {
        return $this->hasMany(PayrollDebt::class);
    }

    public function debtPayments(): HasMany
    {
        return $this->hasMany(PayrollDebtPayment::class);
    }
}
