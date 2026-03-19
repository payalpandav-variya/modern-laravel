<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('daily_payliance_settlement_jobs', function (Blueprint $table) {
            $table->datetime('window_start')->nullable()->after('job_date');
            $table->datetime('window_end')->nullable()->after('window_start');
        });

        Schema::table('daily_payliance_gateway_jobs', function (Blueprint $table) {
            $table->datetime('window_start')->nullable()->after('job_date');
            $table->datetime('window_end')->nullable()->after('window_start');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('daily_payliance_settlement_jobs', function (Blueprint $table) {
            $table->dropColumn(['window_start', 'window_end']);
        });

        Schema::table('daily_payliance_gateway_jobs', function (Blueprint $table) {
            $table->dropColumn(['window_start', 'window_end']);
        });
    }
};
