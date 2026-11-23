<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('invitation_codes', function (Blueprint $table) {
            $table->id();
            $table->string('code', 32)->unique('uk_invitation_codes_code');
            $table->string('description', 255)->nullable();
            $table->foreignId('household_id')->nullable()->constrained('households')->nullOnDelete()->cascadeOnUpdate();
            $table->unsignedInteger('max_uses')->nullable();
            $table->unsignedInteger('used_count')->default(0);
            $table->dateTime('expires_at')->nullable();
            $table->boolean('is_active')->default(true);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete()->cascadeOnUpdate();
            $table->timestamps();

            $table->index(['is_active', 'expires_at'], 'idx_invitation_codes_active_exp');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('invitation_codes');
    }
};
