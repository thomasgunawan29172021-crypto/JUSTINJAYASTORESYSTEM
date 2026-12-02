<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('attendances', function (Blueprint $table) {
            $table->unsignedInteger('clock_in_accuracy_m')->nullable()->after('clock_in_distance_m');
            $table->unsignedInteger('clock_out_accuracy_m')->nullable()->after('clock_out_distance_m');
        });
    }

    public function down(): void
    {
        Schema::table('attendances', function (Blueprint $table) {
            $table->dropColumn(['clock_in_accuracy_m', 'clock_out_accuracy_m']);
        });
    }
};
