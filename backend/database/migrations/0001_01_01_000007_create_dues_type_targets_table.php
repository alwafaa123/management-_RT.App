<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('dues_type_targets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('dues_type_id')->constrained('dues_types')->cascadeOnDelete()->cascadeOnUpdate();
            $table->foreignId('household_id')->constrained('households')->cascadeOnDelete()->cascadeOnUpdate();
            $table->decimal('custom_amount', 15, 2)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['dues_type_id', 'household_id'], 'uk_dues_type_targets_pair');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('dues_type_targets');
    }
};
