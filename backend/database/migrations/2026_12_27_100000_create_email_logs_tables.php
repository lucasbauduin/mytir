<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('email_logs', function (Blueprint $table) {
            $table->id();
            $table->char('uuid', 36)->unique('email_logs_uuid_unique');
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('recipient', 254);
            $table->string('subject', 255);
            $table->string('type', 100);
            $table->string('status', 20);
            $table->text('error_message')->nullable();
            $table->unsignedInteger('attempt_count')->default(0);
            $table->timestamp('sent_at')->nullable();
            $table->timestamps();

            $table->index(['status', 'created_at'], 'email_logs_status_created_index');
            $table->index(['type', 'created_at'], 'email_logs_type_created_index');
            $table->index('recipient', 'email_logs_recipient_index');
            $table->foreign('user_id', 'email_logs_user_id_foreign')->references('id')->on('users')->restrictOnDelete();
        });

        Schema::create('email_attempts', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('email_log_id');
            $table->string('status', 20);
            $table->text('failure_reason')->nullable();
            $table->timestamp('attempted_at');
            $table->timestamps();

            $table->index(['email_log_id', 'attempted_at'], 'email_attempts_log_attempted_index');
            $table->foreign('email_log_id', 'email_attempts_email_log_id_foreign')
                ->references('id')->on('email_logs')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('email_attempts');
        Schema::dropIfExists('email_logs');
    }
};
