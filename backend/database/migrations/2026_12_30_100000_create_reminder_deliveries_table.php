<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('reminder_deliveries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users', indexName: 'reminder_deliveries_user_id_foreign')->restrictOnDelete();
            $table->foreignId('series_id')->constrained('series', indexName: 'reminder_deliveries_series_id_foreign')->restrictOnDelete();
            $table->foreignId('registration_id')->constrained('registrations', indexName: 'reminder_deliveries_registration_id_foreign')->restrictOnDelete();
            $table->string('type', 30);
            $table->timestamp('due_at');
            $table->timestamp('created_at')->useCurrent();

            // Idempotence : un seul rappel par destinataire, série et type, même après annulation puis réinscription.
            $table->unique(['user_id', 'series_id', 'type'], 'reminder_deliveries_user_series_type_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('reminder_deliveries');
    }
};
