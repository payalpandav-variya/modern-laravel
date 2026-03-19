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
        Schema::table('daily_payliance_gateway_ingestion_jobs', function (Blueprint $table) {
            $table->index('gateway_id');
            $table->index('daily_payliance_ingestion_job_id');
        });

        Schema::table('daily_payliance_transaction_updates', function (Blueprint $table) {
            $table->index('daily_payliance_gateway_ingestion_job_id');
            $table->index('transaction_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('daily_payliance_gateway_ingestion_jobs', function (Blueprint $table) {
            $table->dropIndex(['gateway_id']);
            $table->dropIndex(['daily_payliance_ingestion_job_id']);
        });

        Schema::table('daily_payliance_transaction_updates', function (Blueprint $table) {
            $table->dropIndex(['daily_payliance_gateway_ingestion_job_id']);
            $table->dropIndex(['transaction_id']);
        });
    }
};
