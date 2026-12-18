<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('email_logs', function (Blueprint $table) {
            $table->foreignId('registration_id')->nullable()->after('news_id')
                ->constrained('registrations', indexName: 'email_logs_registration_id_foreign')->restrictOnDelete();
            $table->foreignId('competition_id')->nullable()->after('registration_id')
                ->constrained('competitions', indexName: 'email_logs_competition_id_foreign')->restrictOnDelete();
            $table->foreignId('subject_user_id')->nullable()->after('competition_id')
                ->constrained('users', indexName: 'email_logs_subject_user_id_foreign')->restrictOnDelete();
            $table->unsignedInteger('cancelled_count')->nullable()->after('subject_user_id');
        });
    }

    public function down(): void
    {
        Schema::table('email_logs', function (Blueprint $table) {
            $table->dropForeign('email_logs_registration_id_foreign');
            $table->dropForeign('email_logs_competition_id_foreign');
            $table->dropForeign('email_logs_subject_user_id_foreign');
            $table->dropColumn(['registration_id', 'competition_id', 'subject_user_id', 'cancelled_count']);
        });
    }
};
