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
        Schema::create('merchant_user', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->ulid('merchant_id')->references('id')->on('merchants');
            $table->ulid('user_id')->references('id')->on('users');
            $table->timestamp('created_at', 3)->useCurrent();
            $table->timestamp('updated_at', 3)->nullable();

            // Ensure a unique association between a merchant and an user
            // to prevent duplicate many to many relationships.
            $table->unique(['user_id', 'merchant_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('merchant_user');
    }
};
