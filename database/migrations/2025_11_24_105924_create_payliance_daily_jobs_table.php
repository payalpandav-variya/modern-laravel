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
        Schema::create('daily_payliance_settlement_jobs', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->integer('gateways_to_be_processed');
            $table->integer('gateways_processed')->default(0);
            $table->string('fetch_status'); // In progress, awaiting retry, awaiting processing.
            $table->integer('attempts')->default(0);
            $table->dateTime('job_date');
            $table->dateTime('last_attempted_at');
            $table->dateTime('completed_at')->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('daily_payliance_settlement_jobs');
    }
};
