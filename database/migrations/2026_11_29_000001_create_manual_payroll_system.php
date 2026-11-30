<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->uuid('payroll_uuid')->nullable()->unique()->after('id');
            $table->softDeletes();
        });

        DB::table('users')->whereNull('payroll_uuid')->orderBy('id')->each(function ($user) {
            DB::table('users')->where('id', $user->id)->update(['payroll_uuid' => (string) Str::uuid()]);
        });

        Schema::create('user_deletion_audits', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('actor_id')->nullable()->index();
            $table->string('actor_name');
            $table->unsignedBigInteger('subject_user_id')->nullable()->index();
            $table->uuid('subject_payroll_uuid')->nullable()->index();
            $table->string('subject_name');
            $table->string('subject_email')->nullable();
            $table->string('action', 30)->index();
            $table->text('reason');
            $table->json('metadata')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->timestamp('created_at')->useCurrent();
        });

        Schema::create('payroll_settings', function (Blueprint $table) {
            $table->id();
            $table->string('store_name')->default('Justin Jaya Store');
            $table->unsignedSmallInteger('free_off_days')->default(4);
            $table->unsignedBigInteger('default_off_deduction')->default(100000);
            $table->boolean('forfeit_diligence')->default(true);
            $table->string('paper_size', 20)->default('a4');
            $table->char('current_period', 7);
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('payroll_employees', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->unique()->constrained('users')->nullOnDelete();
            $table->uuid('account_uuid')->nullable()->index();
            $table->string('display_name');
            $table->boolean('is_enrolled')->default(true)->index();
            $table->unsignedBigInteger('diligence_pay')->default(0);
            $table->unsignedBigInteger('custom_off_deduction')->default(0);
            $table->unsignedBigInteger('routine_installment')->default(0);
            $table->json('recurring_deductions')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('payroll_periods', function (Blueprint $table) {
            $table->id();
            $table->char('period', 7)->unique();
            $table->string('store_name');
            $table->unsignedSmallInteger('free_off_days')->default(4);
            $table->unsignedBigInteger('default_off_deduction')->default(100000);
            $table->boolean('forfeit_diligence')->default(true);
            $table->string('paper_size', 20)->default('a4');
            $table->boolean('is_dirty')->default(true)->index();
            $table->unsignedInteger('last_backup_revision')->default(0);
            $table->timestamp('last_backup_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->foreignId('finished_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('payroll_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('payroll_period_id')->constrained()->cascadeOnDelete();
            $table->foreignId('payroll_employee_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->uuid('account_uuid')->nullable()->index();
            $table->string('account_name');
            $table->string('payroll_name');
            $table->unsignedBigInteger('base_salary')->default(0);
            $table->unsignedBigInteger('diligence_pay')->default(0);
            $table->unsignedBigInteger('overtime_pay')->default(0);
            $table->unsignedBigInteger('incentive_pay')->default(0);
            $table->unsignedSmallInteger('off_days')->default(0);
            $table->unsignedBigInteger('off_deduction_rate')->default(0);
            $table->json('other_deductions')->nullable();
            $table->unsignedBigInteger('debt_deduction')->default(0);
            $table->unsignedBigInteger('routine_installment')->default(0);
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['payroll_period_id', 'payroll_employee_id'], 'payroll_entry_employee_period_unique');
        });

        Schema::create('payroll_debts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('payroll_employee_id')->constrained()->cascadeOnDelete();
            $table->date('debt_date')->nullable();
            $table->unsignedBigInteger('amount');
            $table->string('description')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('payroll_debt_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('payroll_employee_id')->constrained()->cascadeOnDelete();
            $table->foreignId('payroll_period_id')->nullable()->constrained()->nullOnDelete();
            $table->date('payment_date')->nullable();
            $table->char('period', 7)->nullable()->index();
            $table->unsignedBigInteger('amount');
            $table->string('source', 20)->default('manual');
            $table->string('description')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['payroll_employee_id', 'payroll_period_id', 'source'], 'payroll_payment_source_unique');
        });

        Schema::create('payroll_backups', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->char('period', 7)->index();
            $table->unsignedInteger('revision');
            $table->string('kind', 30);
            $table->string('label');
            $table->json('payload');
            $table->char('checksum', 64);
            $table->json('editors')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('creator_name');
            $table->text('note')->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->unique(['period', 'revision']);
        });

        Schema::create('payroll_audits', function (Blueprint $table) {
            $table->id();
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('actor_name');
            $table->string('event', 80)->index();
            $table->char('period', 7)->nullable()->index();
            $table->foreignId('payroll_employee_id')->nullable()->constrained()->nullOnDelete();
            $table->string('employee_name')->nullable();
            $table->string('subject_type')->nullable();
            $table->unsignedBigInteger('subject_id')->nullable();
            $table->json('before_data')->nullable();
            $table->json('after_data')->nullable();
            $table->json('metadata')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->timestamp('created_at')->useCurrent();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payroll_audits');
        Schema::dropIfExists('payroll_backups');
        Schema::dropIfExists('payroll_debt_payments');
        Schema::dropIfExists('payroll_debts');
        Schema::dropIfExists('payroll_entries');
        Schema::dropIfExists('payroll_periods');
        Schema::dropIfExists('payroll_employees');
        Schema::dropIfExists('payroll_settings');
        Schema::dropIfExists('user_deletion_audits');

        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique(['payroll_uuid']);
            $table->dropColumn(['payroll_uuid', 'deleted_at']);
        });
    }
};
