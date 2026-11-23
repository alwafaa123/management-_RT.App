<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('dues_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('dues_bill_id')->constrained('dues_bills')->restrictOnDelete()->cascadeOnUpdate();
            $table->foreignId('submitted_by')->constrained('users')->restrictOnDelete()->cascadeOnUpdate();
            $table->unsignedTinyInteger('attempt_number')->default(1);
            $table->decimal('paid_amount', 15, 2);
            $table->date('payment_date');
            $table->string('payment_channel', 100)->nullable();
            $table->string('sender_account_name', 150)->nullable();
            $table->string('proof_file_path', 500);
            $table->string('proof_original_name', 255);
            $table->string('proof_mime_type', 100);
            $table->unsignedInteger('proof_file_size');
            $table->enum('verification_status', ['pending', 'approved', 'rejected'])->default('pending');
            $table->foreignId('verified_by')->nullable()->constrained('users')->restrictOnDelete()->cascadeOnUpdate();
            $table->dateTime('verified_at')->nullable();
            $table->string('rejection_reason', 500)->nullable();
            $table->timestamps();

            $table->unique(['dues_bill_id', 'attempt_number'], 'uk_dues_payments_bill_attempt');
            // Composite Unique Key untuk target Composite Foreign Key dari dues_bill_settlements
            $table->unique(['id', 'dues_bill_id'], 'uk_dues_payments_id_bill_pair');
            $table->index(['verification_status', 'created_at'], 'idx_dues_payments_status_created');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('dues_payments');
    }
};
