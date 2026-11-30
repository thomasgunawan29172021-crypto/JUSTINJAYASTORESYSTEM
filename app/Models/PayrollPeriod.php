<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PayrollPeriod extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'free_off_days' => 'integer',
            'default_off_deduction' => 'integer',
            'forfeit_diligence' => 'boolean',
            'is_dirty' => 'boolean',
            'last_backup_at' => 'datetime',
            'finished_at' => 'datetime',
        ];
    }

    public function entries(): HasMany
    {
        return $this->hasMany(PayrollEntry::class);
    }
}
