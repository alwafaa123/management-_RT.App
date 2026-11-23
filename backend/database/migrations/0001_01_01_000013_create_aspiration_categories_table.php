<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('aspiration_categories', function (Blueprint $table) {
            $table->id();
            $table->string('name', 150)->unique('uk_aspiration_categories_name');
            $table->string('slug', 150)->unique('uk_aspiration_categories_slug');
            $table->string('description', 500)->nullable();
            $table->unsignedTinyInteger('display_order')->default(1);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('aspiration_categories');
    }
};
