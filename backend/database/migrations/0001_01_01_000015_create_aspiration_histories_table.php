<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('aspiration_histories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('aspiration_id')->constrained('aspirations')->cascadeOnDelete()->cascadeOnUpdate();
            $table->foreignId('changed_by')->constrained('users')->restrictOnDelete()->cascadeOnUpdate();
            $table->enum('old_status', ['diajukan', 'diproses', 'selesai', 'ditolak'])->nullable();
            $table->enum('new_status', ['diajukan', 'diproses', 'selesai', 'ditolak']);
            $table->text('response_note')->nullable();
            $table->string('attachment_file_path', 500)->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['aspiration_id', 'created_at'], 'idx_aspiration_histories_aspiration_created');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('aspiration_histories');
    }
};
