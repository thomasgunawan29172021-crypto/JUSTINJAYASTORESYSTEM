<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('payroll_entries', 'is_included')) {
            Schema::table('payroll_entries', function (Blueprint $table) {
                $table->boolean('is_included')->default(true)->index()->after('routine_installment');
            });
        }

        // Existing current-period entries belonging to employees already removed
        // must not suddenly reappear in printouts after this migration.
        if (Schema::hasTable('payroll_settings') && Schema::hasTable('payroll_periods')) {
            $currentPeriod = DB::table('payroll_settings')->value('current_period');
            $periodId = $currentPeriod
                ? DB::table('payroll_periods')->where('period', $currentPeriod)->value('id')
                : null;
            $removedEmployeeIds = DB::table('payroll_employees')
                ->where('is_enrolled', false)
                ->pluck('id');

            if ($periodId && $removedEmployeeIds->isNotEmpty()) {
                DB::table('payroll_entries')
                    ->where('payroll_period_id', $periodId)
                    ->whereIn('payroll_employee_id', $removedEmployeeIds)
                    ->update(['is_included' => false]);
            }
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('payroll_entries', 'is_included')) {
            Schema::table('payroll_entries', function (Blueprint $table) {
                $table->dropColumn('is_included');
            });
        }
    }
};
