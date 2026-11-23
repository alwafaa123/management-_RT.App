<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cash_transaction_categories', function (Blueprint $table) {
            $table->id();
            $table->string('name', 100);
            $table->enum('type', ['income', 'expense']);
            $table->string('code', 30)->unique('uk_cash_categories_code');
            $table->boolean('is_system_locked')->default(false);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            // Composite Unique Key untuk target Composite Foreign Key dari cash_transactions
            $table->unique(['id', 'type'], 'uk_cash_categories_id_type_pair');
            $table->index(['type', 'is_active'], 'idx_cash_categories_type_active');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cash_transaction_categories');
    }
};
