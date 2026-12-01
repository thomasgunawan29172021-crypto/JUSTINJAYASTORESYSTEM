<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payroll_publications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('payroll_period_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('payroll_entry_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('payroll_employee_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->uuid('account_uuid')->index();
            $table->string('period', 7)->index();
            $table->string('employee_name', 100);
            $table->json('payload');
            $table->unsignedInteger('revision')->default(1);
            $table->timestamp('published_at');
            $table->foreignId('published_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['period', 'account_uuid'], 'payroll_publication_period_account_unique');
        });

        Schema::create('payroll_publication_notifications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('payroll_publication_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('period', 7)->index();
            $table->unsignedInteger('revision')->default(1);
            $table->timestamp('read_at')->nullable()->index();
            $table->timestamps();

            $table->unique(
                ['payroll_publication_id', 'user_id', 'revision'],
                'payroll_publication_notification_unique'
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payroll_publication_notifications');
        Schema::dropIfExists('payroll_publications');
    }
};
