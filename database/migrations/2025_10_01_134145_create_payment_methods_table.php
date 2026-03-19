<?php

use App\Enums\AccountType;
use App\Enums\GatewayPaymentType;
use App\Models\Customer;
use App\Models\Merchant;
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
        Schema::create('payment_methods', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignIdFor(Merchant::class)->nullable();
            $table->foreignIdFor(Customer::class)->nullable();
            $table->enum('payment_type', array_column(GatewayPaymentType::cases(), 'value'));
            $table->enum('account_type', array_column(AccountType::cases(), 'value'));
            $table->text('account_number');
            $table->text('routing_number');
            $table->string('account_last4', 4);
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('payment_methods');
    }
};
