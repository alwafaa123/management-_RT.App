<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('app_settings', function (Blueprint $table) {
            $table->id();
            $table->string('setting_key', 100)->unique('uk_app_settings_key');
            $table->text('setting_value')->nullable();
            $table->enum('value_type', ['string', 'integer', 'boolean', 'json'])->default('string');
            $table->enum('setting_group', ['identity', 'payment_bank', 'billing_config', 'receipt_config'])->default('identity');
            $table->string('description', 255)->nullable();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete()->cascadeOnUpdate();
            $table->timestamps();

            $table->index('setting_group', 'idx_app_settings_group');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('app_settings');
    }
};
