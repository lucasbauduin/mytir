<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->char('uuid', 36)->unique('users_uuid_unique');
            $table->string('last_name', 120);
            $table->string('first_name', 120);
            $table->string('email', 254)->unique('users_email_unique');
            $table->string('password')->nullable();
            $table->string('phone', 40)->nullable();
            $table->string('license_number', 60)->nullable();
            $table->date('birth_date')->nullable();
            $table->string('sex', 20)->nullable();
            $table->string('role', 40);
            $table->string('status', 30);
            $table->timestamp('email_verified_at')->nullable();
            $table->timestamps();

            $table->index(['role', 'status'], 'users_role_status_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('users');
    }
};
