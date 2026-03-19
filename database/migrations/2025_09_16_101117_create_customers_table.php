<?php

use App\Enums\CustomerType;
use App\Models\Merchant;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('customers', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignIdFor(Merchant::class);
            $table->enum('type', array_column(CustomerType::cases(), 'value'));
            $table->string('business_name', 255)->nullable();
            $table->string('street_1', 255)->nullable();
            $table->string('street_2', 255)->nullable();
            $table->string('city', 100)->nullable();
            $table->string('state_province', 100)->nullable();
            $table->string('country', 100)->nullable();
            $table->string('postal_code', 20)->nullable();
            $table->string('phone', 20)->nullable();
            $emailColumn = $table->string('email', 191)->nullable();
            // SQLite is case-sensitive by default, so we use 'nocase' for case-insensitive email lookups.
            // Do NOT apply on MySQL — it will break the migration.
            if (Schema::getConnection()->getDriverName() === 'sqlite') {
                $emailColumn->collation('nocase');
            }
            $table->string('first_name', 255)->nullable();
            $table->string('last_name', 255)->nullable();
            $table->timestamps();

            // Ensure unique email per merchant
            $table->unique(['merchant_id', 'email']);

            // Customers are fetched based upon the merchant.
            $table->index('merchant_id');

            // Sort optimization for large datasets
            $table->index(['merchant_id', 'email']);
            $table->index(['merchant_id', 'first_name']);
            $table->index(['merchant_id', 'last_name']);
            $table->index(['merchant_id', 'business_name']);
        });

        if (Schema::getConnection()->getDriverName() === 'pgsql') {
            // Enable trigram support
            DB::statement('CREATE EXTENSION IF NOT EXISTS pg_trgm;');

            // Single GIN index for fast substring search on multiple columns
            DB::statement('
                CREATE INDEX customers_trgm_search_idx
                ON customers
                USING gin (
                    (LOWER(email)) gin_trgm_ops,
                    (LOWER(first_name)) gin_trgm_ops,
                    (LOWER(last_name)) gin_trgm_ops,
                    (LOWER(business_name)) gin_trgm_ops
                );
            ');
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (Schema::getConnection()->getDriverName() === 'pgsql') {
            DB::statement('DROP INDEX IF EXISTS customers_trgm_search_idx;');
        }

        Schema::dropIfExists('customers');
    }
};
