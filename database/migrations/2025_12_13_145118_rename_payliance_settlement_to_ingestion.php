<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        // Rename the main ingestion jobs table
        Schema::rename('daily_payliance_settlement_jobs', 'daily_payliance_ingestion_jobs');

        // Rename the foreign key column in gateway jobs table
        Schema::table('daily_payliance_gateway_jobs', function ($table) {
            $table->renameColumn('daily_payliance_settlement_job_id', 'daily_payliance_ingestion_job_id');
        });

        // Rename the gateway jobs table
        Schema::rename('daily_payliance_gateway_jobs', 'daily_payliance_gateway_ingestion_jobs');

        // Rename the foreign key column in transaction updates table
        Schema::table('daily_payliance_transaction_updates', function ($table) {
            $table->renameColumn('daily_payliance_gateway_job_id', 'daily_payliance_gateway_ingestion_job_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // Rename the foreign key column back in transaction updates table
        Schema::table('daily_payliance_transaction_updates', function ($table) {
            $table->renameColumn('daily_payliance_gateway_ingestion_job_id', 'daily_payliance_gateway_job_id');
        });

        // Rename the gateway jobs table back
        Schema::rename('daily_payliance_gateway_ingestion_jobs', 'daily_payliance_gateway_jobs');

        // Rename the foreign key column back in gateway jobs table
        Schema::table('daily_payliance_gateway_jobs', function ($table) {
            $table->renameColumn('daily_payliance_ingestion_job_id', 'daily_payliance_settlement_job_id');
        });

        // Rename the main table back
        Schema::rename('daily_payliance_ingestion_jobs', 'daily_payliance_settlement_jobs');
    }
};
