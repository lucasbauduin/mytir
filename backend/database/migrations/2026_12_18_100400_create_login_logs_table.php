<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('login_logs', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('email_attempted', 254)->nullable();
            $table->string('ip_address', 45);
            $table->text('user_agent')->nullable();
            $table->string('event_type', 30);
            $table->timestamp('created_at')->nullable();

            $table->index(['user_id', 'created_at'], 'login_logs_user_created_index');
            $table->index('created_at', 'login_logs_created_at_index');
            $table->foreign('user_id', 'login_logs_user_id_foreign')
                ->references('id')->on('users')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('login_logs');
    }
};
