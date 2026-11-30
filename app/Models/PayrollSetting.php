<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PayrollSetting extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'free_off_days' => 'integer',
            'default_off_deduction' => 'integer',
            'forfeit_diligence' => 'boolean',
        ];
    }
}
