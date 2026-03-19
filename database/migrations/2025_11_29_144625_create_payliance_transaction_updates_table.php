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
        Schema::create('daily_payliance_transaction_updates', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->ulid('gateway_id');
            $table->ulid('transaction_id');
            $table->ulid('daily_payliance_gateway_job_id');
            $table->text('raw');
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('daily_payliance_transaction_updates');
    }
};
