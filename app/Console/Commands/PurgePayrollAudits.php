<?php

namespace App\Console\Commands;

use App\Models\PayrollAudit;
use Illuminate\Console\Command;

class PurgePayrollAudits extends Command
{
    private const RETENTION_DAYS = 30;

    protected $signature = 'payroll:purge-audits';

    protected $description = 'Hapus log aktivitas payroll yang sudah lebih dari 30 hari';

    public function handle(): int
    {
        $deleted = PayrollAudit::query()
            ->where('created_at', '<', now()->subDays(self::RETENTION_DAYS))
            ->delete();

        $this->info("{$deleted} log aktivitas payroll yang berumur lebih dari 30 hari dihapus.");

        return self::SUCCESS;
    }
}
