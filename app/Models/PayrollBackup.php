<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PayrollBackup extends Model
{
    public $timestamps = false;

    protected $guarded = [];

    protected static function booted(): void
    {
        static::updating(fn () => throw new \LogicException('Backup payroll bersifat immutable dan tidak boleh diubah.'));
        static::deleting(fn () => throw new \LogicException('Backup payroll bersifat immutable dan tidak boleh dihapus.'));
    }

    protected function casts(): array
    {
        return ['payload' => 'array', 'editors' => 'array', 'created_at' => 'datetime'];
    }

    public function getRouteKeyName(): string
    {
        return 'uuid';
    }
}
