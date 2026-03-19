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
            $table->unsignedInteger('gateways_to_settle')->nullable();
            $table->unsignedInteger('gateways_settled')->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('daily_payliance_ingestion_jobs', function (Blueprint $table) {
            $table->dropColumn('gateways_to_settle');
            $table->dropColumn('gateways_settled');
        });
    }
};
