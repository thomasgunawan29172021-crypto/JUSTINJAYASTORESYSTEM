<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PayrollDebt extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['debt_date' => 'date', 'amount' => 'integer'];
    }

    public function payrollEmployee(): BelongsTo
    {
        return $this->belongsTo(PayrollEmployee::class);
    }
}
