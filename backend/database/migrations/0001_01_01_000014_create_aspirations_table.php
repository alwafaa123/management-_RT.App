<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('aspirations', function (Blueprint $table) {
            $table->id();
            $table->string('ticket_number', 40)->unique('uk_aspirations_ticket_number');
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete()->cascadeOnUpdate();
            $table->foreignId('household_id')->constrained('households')->restrictOnDelete()->cascadeOnUpdate();
            $table->foreignId('category_id')->constrained('aspiration_categories')->restrictOnDelete()->cascadeOnUpdate();
            $table->enum('submission_type', ['aspirasi', 'kritik', 'saran', 'usulan', 'pengaduan'])->default('aspirasi');
            $table->string('title', 200);
            $table->text('description');
            $table->string('location_detail', 255)->nullable();
            $table->string('photo_file_path', 500)->nullable();
            $table->string('photo_original_name', 255)->nullable();
            $table->string('photo_mime_type', 100)->nullable();
            $table->unsignedInteger('photo_file_size')->nullable();
            $table->enum('status', ['diajukan', 'diproses', 'selesai', 'ditolak'])->default('diajukan');
            $table->text('latest_admin_response')->nullable();
            $table->text('rejection_reason')->nullable();
            $table->foreignId('handled_by')->nullable()->constrained('users')->nullOnDelete()->cascadeOnUpdate();
            $table->dateTime('handled_at')->nullable();
            $table->dateTime('resolved_at')->nullable();
            $table->timestamps();

            $table->index(['category_id', 'status', 'created_at'], 'idx_aspirations_category_status_created');
            $table->index(['user_id', 'status'], 'idx_aspirations_user_status');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('aspirations');
    }
};
