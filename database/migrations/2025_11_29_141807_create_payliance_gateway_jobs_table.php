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
        Schema::create('daily_payliance_gateway_jobs', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->ulid('gateway_id');
            $table->ulid('daily_payliance_settlement_job_id');
            $table->string('fetch_status'); // In progress, awaiting retry, awaiting processing.
            $table->dateTime('job_date');
            $table->integer('attempts')->default(0);
            $table->dateTime('last_attempted_at');
            $table->dateTime('completed_at')->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('daily_payliance_gateway_jobs');
    }
};
