<?php

use App\Enums\GatewayPaymentType;
use App\Enums\GatewayStatus;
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
        Schema::create('gateways', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->ulid('merchant_id');
            $table->enum('payment_type', array_column(GatewayPaymentType::cases(), 'value'));
            $table->string('gateway_adapter', 100);
            $table->text('credentials');
            $table->enum('status', array_column(GatewayStatus::cases(), 'value'))
                ->default(GatewayStatus::Inactive->value);
            $table->timestamps();
            $table->softDeletes();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('gateways');
    }
};
