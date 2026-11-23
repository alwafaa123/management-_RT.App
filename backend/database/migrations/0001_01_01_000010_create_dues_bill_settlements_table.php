<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('dues_bill_settlements', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('dues_bill_id')->unique('uk_settlements_bill');
            $table->unsignedBigInteger('dues_payment_id')->unique('uk_settlements_payment');
            $table->string('receipt_number', 50)->unique('uk_settlements_receipt_number');
            $table->string('receipt_file_path', 500);
            $table->dateTime('receipt_issued_at');
            $table->timestamps();

            $table->foreign('dues_bill_id', 'fk_settlements_bill')
                  ->references('id')
                  ->on('dues_bills')
                  ->restrictOnDelete()
                  ->cascadeOnUpdate();

            // Composite Foreign Key menjamin dues_payment_id milik dues_bill_id yang sama
            $table->foreign(['dues_payment_id', 'dues_bill_id'], 'fk_settlements_payment_bill_pair')
                  ->references(['id', 'dues_bill_id'])
                  ->on('dues_payments')
                  ->restrictOnDelete()
                  ->cascadeOnUpdate();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('dues_bill_settlements');
    }
};
