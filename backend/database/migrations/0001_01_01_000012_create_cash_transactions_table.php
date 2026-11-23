<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cash_transactions', function (Blueprint $table) {
            $table->id();
            $table->string('reference_number', 40)->unique('uk_cash_transactions_ref_number');
            $table->unsignedBigInteger('category_id');
            $table->enum('transaction_type', ['income', 'expense']);
            $table->enum('source_type', ['dues_payment', 'manual_income', 'manual_expense', 'reversal_adjustment']);
            $table->foreignId('settlement_id')->nullable()->unique('uk_cash_transactions_settlement')->constrained('dues_bill_settlements')->restrictOnDelete()->cascadeOnUpdate();
            $table->foreignId('reversal_of_transaction_id')->nullable()->constrained('cash_transactions')->restrictOnDelete()->cascadeOnUpdate();
            $table->date('transaction_date');
            $table->decimal('amount', 15, 2);
            $table->string('title', 200);
            $table->text('description')->nullable();
            $table->string('attachment_file_path', 500)->nullable();
            $table->string('attachment_original_name', 255)->nullable();
            $table->string('attachment_mime_type', 100)->nullable();
            $table->unsignedInteger('attachment_file_size')->nullable();
            $table->enum('status', ['posted', 'voided'])->default('posted');
            $table->string('voided_reason', 500)->nullable();
            $table->foreignId('voided_by')->nullable()->constrained('users')->nullOnDelete()->cascadeOnUpdate();
            $table->dateTime('voided_at')->nullable();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete()->cascadeOnUpdate();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete()->cascadeOnUpdate();
            $table->timestamps();

            // Composite Foreign Key menjaga kesesuaian kategori dengan tipe transaksi (income/expense)
            $table->foreign(['category_id', 'transaction_type'], 'fk_cash_transactions_category_type_pair')
                  ->references(['id', 'type'])
                  ->on('cash_transaction_categories')
                  ->restrictOnDelete()
                  ->cascadeOnUpdate();

            $table->index(['transaction_date', 'transaction_type', 'status'], 'idx_cash_transactions_date_type_status');
        });

        DB::statement("ALTER TABLE cash_transactions ADD CONSTRAINT chk_cash_source_consistency CHECK (
            (source_type = 'manual_income' AND transaction_type = 'income' AND settlement_id IS NULL) OR
            (source_type = 'manual_expense' AND transaction_type = 'expense' AND settlement_id IS NULL AND attachment_file_path IS NOT NULL) OR
            (source_type = 'dues_payment' AND transaction_type = 'income' AND settlement_id IS NOT NULL) OR
            (source_type = 'reversal_adjustment' AND reversal_of_transaction_id IS NOT NULL)
        )");
    }

    public function down(): void
    {
        Schema::dropIfExists('cash_transactions');
    }
};
