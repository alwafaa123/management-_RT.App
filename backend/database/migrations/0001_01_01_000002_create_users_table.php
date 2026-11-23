<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->foreignId('household_id')->nullable()->constrained('households')->restrictOnDelete()->cascadeOnUpdate();
            $table->unsignedBigInteger('invitation_code_id')->nullable();
            $table->string('name', 150);
            $table->string('email', 150)->unique('uk_users_email');
            $table->string('phone_number', 25)->unique('uk_users_phone_number');
            $table->string('password', 255);
            $table->enum('role', ['admin', 'warga'])->default('warga');
            $table->string('admin_title', 100)->nullable();
            $table->enum('account_status', ['pending', 'active', 'rejected', 'inactive'])->default('pending');
            
            // Virtual Generated Column untuk menjaga maksimal 1 akun warga aktif per rumah
            $table->unsignedTinyInteger('active_household_lock')
                  ->virtualAs("CASE WHEN role = 'warga' AND account_status = 'active' AND household_id IS NOT NULL THEN 1 ELSE NULL END");

            $table->string('rejection_reason', 500)->nullable();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete()->cascadeOnUpdate();
            $table->dateTime('approved_at')->nullable();
            $table->dateTime('last_login_at')->nullable();
            $table->timestamps();

            $table->unique(['household_id', 'active_household_lock'], 'uk_users_one_active_warga_per_household');
            $table->index(['role', 'account_status'], 'idx_users_role_status');
        });

        DB::statement("ALTER TABLE users ADD CONSTRAINT chk_warga_must_have_household CHECK (role = 'admin' OR household_id IS NOT NULL)");
    }

    public function down(): void
    {
        Schema::dropIfExists('users');
    }
};
