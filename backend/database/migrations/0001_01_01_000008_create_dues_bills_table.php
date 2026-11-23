<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('dues_bills', function (Blueprint $table) {
            $table->id();
            $table->string('bill_number', 40)->unique('uk_dues_bills_bill_number');
            $table->foreignId('dues_type_id')->constrained('dues_types')->restrictOnDelete()->cascadeOnUpdate();
            $table->foreignId('household_id')->constrained('households')->restrictOnDelete()->cascadeOnUpdate();
            $table->unsignedSmallInteger('period_year');
            $table->unsignedTinyInteger('period_month')->default(0);
            $table->string('billing_event_code', 50)->default('REGULAR');
            $table->decimal('amount', 15, 2);
            $table->date('due_date');
            $table->enum('status', ['unpaid', 'pending_verification', 'paid', 'overdue', 'waived'])->default('unpaid');
            $table->enum('generation_method', ['manual', 'auto_scheduler', 'new_household_trigger'])->default('manual');
            $table->string('notes', 500)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete()->cascadeOnUpdate();
            $table->dateTime('paid_at')->nullable();
            $table->timestamps();

            $table->unique(
                ['household_id', 'dues_type_id', 'period_year', 'period_month', 'billing_event_code'],
                'uk_dues_bills_prevent_duplicate'
            );
            $table->index(['status', 'due_date'], 'idx_dues_bills_status_duedate');
            $table->index(['period_year', 'period_month'], 'idx_dues_bills_period');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('dues_bills');
    }
};
