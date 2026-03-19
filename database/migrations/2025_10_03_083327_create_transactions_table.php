<?php

use App\Enums\Currencies;
use App\Enums\TransactionType;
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
        Schema::create('transactions', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->unsignedBigInteger('amount');
            $table->foreignUlid('merchant_id')->references('id')->on('merchants');
            $table->foreignUlid('customer_id')->references('id')->on('customers');
            $table->foreignUlid('gateway_id')->references('id')->on('gateways');
            $table->foreignUlid('payment_method_id')->nullable()->references('id')->on('payment_methods');
            $table->enum('currency', array_column(Currencies::cases(), 'value'));
            $table->enum('transaction_type', array_column(TransactionType::cases(), 'value'));
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('transactions');
    }
};
