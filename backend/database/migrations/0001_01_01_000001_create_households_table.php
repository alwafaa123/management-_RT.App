<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('households', function (Blueprint $table) {
            $table->id();
            $table->string('house_number', 20)->unique('uk_households_house_number');
            $table->string('block_rt_note', 100)->nullable();
            $table->text('kk_number_encrypted')->nullable();
            $table->text('nik_head_encrypted')->nullable();
            $table->char('kk_number_hash', 64)->nullable()->unique('uk_households_kk_hash');
            $table->string('head_of_family_name', 150);
            $table->enum('residence_status', ['tetap', 'kontrak', 'kosong'])->default('tetap');
            $table->boolean('is_billable')->default(true);
            $table->timestamps();

            $table->index(['residence_status', 'is_billable'], 'idx_households_status_billable');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('households');
    }
};
