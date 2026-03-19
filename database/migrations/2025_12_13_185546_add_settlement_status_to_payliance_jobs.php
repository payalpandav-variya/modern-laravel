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
        Schema::table('daily_payliance_ingestion_jobs', function (Blueprint $table) {
            $table->string('settlement_status')->nullable();
        });

        Schema::table('daily_payliance_gateway_ingestion_jobs', function (Blueprint $table) {
            $table->string('settlement_status')->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('daily_payliance_ingestion_jobs', function (Blueprint $table) {
            $table->dropColumn('settlement_status');
        });

        Schema::table('daily_payliance_gateway_ingestion_jobs', function (Blueprint $table) {
            $table->dropColumn('settlement_status');
        });
    }
};
