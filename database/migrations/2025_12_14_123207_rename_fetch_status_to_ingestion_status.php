<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('daily_payliance_ingestion_jobs', function (Blueprint $table) {
            $table->renameColumn('fetch_status', 'ingestion_status');
        });

        Schema::table('daily_payliance_gateway_ingestion_jobs', function (Blueprint $table) {
            $table->renameColumn('fetch_status', 'ingestion_status');
        });

        // Update existing values to new naming
        DB::table('daily_payliance_ingestion_jobs')
            ->where('ingestion_status', 'fetch in progress')
            ->update(['ingestion_status' => 'ingesting']);

        DB::table('daily_payliance_ingestion_jobs')
            ->where('ingestion_status', 'fetching')
            ->update(['ingestion_status' => 'ingesting']);

        DB::table('daily_payliance_ingestion_jobs')
            ->where('ingestion_status', 'awaiting processing')
            ->update(['ingestion_status' => 'ingested']);

        DB::table('daily_payliance_gateway_ingestion_jobs')
            ->where('ingestion_status', 'fetch in progress')
            ->update(['ingestion_status' => 'ingesting']);

        DB::table('daily_payliance_gateway_ingestion_jobs')
            ->where('ingestion_status', 'fetching')
            ->update(['ingestion_status' => 'ingesting']);

        DB::table('daily_payliance_gateway_ingestion_jobs')
            ->where('ingestion_status', 'awaiting processing')
            ->update(['ingestion_status' => 'ingested']);

        // Update settlement_status values to new naming
        DB::table('daily_payliance_ingestion_jobs')
            ->where('settlement_status', 'in progress')
            ->update(['settlement_status' => 'settling']);

        DB::table('daily_payliance_ingestion_jobs')
            ->where('settlement_status', 'processed')
            ->update(['settlement_status' => 'settled']);

        DB::table('daily_payliance_gateway_ingestion_jobs')
            ->where('settlement_status', 'in progress')
            ->update(['settlement_status' => 'settling']);

        DB::table('daily_payliance_gateway_ingestion_jobs')
            ->where('settlement_status', 'processed')
            ->update(['settlement_status' => 'settled']);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // Revert ingestion_status values back to old naming
        DB::table('daily_payliance_ingestion_jobs')
            ->where('ingestion_status', 'ingesting')
            ->update(['ingestion_status' => 'fetch in progress']);

        DB::table('daily_payliance_ingestion_jobs')
            ->where('ingestion_status', 'ingested')
            ->update(['ingestion_status' => 'awaiting processing']);

        DB::table('daily_payliance_gateway_ingestion_jobs')
            ->where('ingestion_status', 'ingesting')
            ->update(['ingestion_status' => 'fetching']);

        DB::table('daily_payliance_gateway_ingestion_jobs')
            ->where('ingestion_status', 'ingested')
            ->update(['ingestion_status' => 'awaiting processing']);

        // Revert settlement_status values back to old naming
        DB::table('daily_payliance_ingestion_jobs')
            ->where('settlement_status', 'settling')
            ->update(['settlement_status' => 'in progress']);

        DB::table('daily_payliance_ingestion_jobs')
            ->where('settlement_status', 'settled')
            ->update(['settlement_status' => 'processed']);

        DB::table('daily_payliance_gateway_ingestion_jobs')
            ->where('settlement_status', 'settling')
            ->update(['settlement_status' => 'in progress']);

        DB::table('daily_payliance_gateway_ingestion_jobs')
            ->where('settlement_status', 'settled')
            ->update(['settlement_status' => 'processed']);

        Schema::table('daily_payliance_ingestion_jobs', function (Blueprint $table) {
            $table->renameColumn('ingestion_status', 'fetch_status');
        });

        Schema::table('daily_payliance_gateway_ingestion_jobs', function (Blueprint $table) {
            $table->renameColumn('ingestion_status', 'fetch_status');
        });
    }
};
