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
        Schema::table('transaction_states', function (Blueprint $table) {
            $table->string('hash', 64)->nullable()->after('date');
            $table->unique(['transaction_id', 'hash']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('transaction_states', function (Blueprint $table) {
            $table->dropUnique(['transaction_id', 'hash']);
            $table->dropColumn('hash');
        });
    }
};
