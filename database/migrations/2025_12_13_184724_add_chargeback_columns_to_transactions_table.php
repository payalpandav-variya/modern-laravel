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
        Schema::table('transactions', function (Blueprint $table) {
            $table->foreignUlid('chargeback_transaction_id')->nullable()->references('id')->on('transactions');
            $table->foreignUlid('original_transaction_id')->nullable()->references('id')->on('transactions');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('transactions', function (Blueprint $table) {
            $table->dropForeign(['chargeback_transaction_id']);
            $table->dropForeign(['original_transaction_id']);
            $table->dropColumn(['chargeback_transaction_id', 'original_transaction_id']);
        });
    }
};
