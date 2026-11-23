<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('dues_types', function (Blueprint $table) {
            $table->id();
            $table->string('name', 150)->unique('uk_dues_types_name');
            $table->text('description')->nullable();
            $table->decimal('default_amount', 15, 2);
            $table->enum('billing_cycle', ['monthly', 'yearly', 'one_time'])->default('monthly');
            $table->unsignedTinyInteger('due_day_of_month')->nullable()->default(10);
            $table->enum('target_scope', ['all_active', 'selected_households'])->default('all_active');
            $table->boolean('auto_generate')->default(false);
            $table->boolean('apply_to_new_households')->default(true);
            $table->boolean('is_active')->default(true);
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete()->cascadeOnUpdate();
            $table->timestamps();

            $table->index(['is_active', 'auto_generate'], 'idx_dues_types_active_auto');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('dues_types');
    }
};
