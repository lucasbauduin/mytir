<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('registrations', function (Blueprint $table) {
            $table->id();
            $table->char('uuid', 36)->unique('registrations_uuid_unique');
            $table->foreignId('user_id')->constrained('users', indexName: 'registrations_user_id_foreign')->restrictOnDelete();
            $table->foreignId('series_id')->constrained('series', indexName: 'registrations_series_id_foreign')->restrictOnDelete();
            $table->string('status', 30);
            $table->string('attendance_status', 30)->default('NOT_RECORDED');
            $table->unsignedBigInteger('previous_registration_id')->nullable();
            $table->foreignId('created_by')->constrained('users', indexName: 'registrations_created_by_foreign')->restrictOnDelete();
            $table->unsignedBigInteger('cancelled_by')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->string('cancellation_reason', 40)->nullable();
            $table->text('cancellation_comment')->nullable();
            $table->timestamps();

            // Colonne générée : non nulle uniquement pour une inscription confirmée, ce qui permet
            // l'unicité (série, compétiteur) des seules inscriptions confirmées (NULL multiples admis).
            $table->unsignedBigInteger('active_user_id')->nullable()->storedAs("CASE WHEN status = 'CONFIRMED' THEN user_id ELSE NULL END");

            $table->unique(['series_id', 'active_user_id'], 'registrations_one_confirmed_per_series');
            $table->index(['series_id', 'status'], 'registrations_series_status_index');
            $table->index(['user_id', 'status'], 'registrations_user_status_index');
            $table->foreign('previous_registration_id', 'registrations_previous_registration_id_foreign')->references('id')->on('registrations')->restrictOnDelete();
            $table->foreign('cancelled_by', 'registrations_cancelled_by_foreign')->references('id')->on('users')->restrictOnDelete();
        });

        DB::statement("ALTER TABLE registrations ADD CONSTRAINT registrations_status_check CHECK (status IN ('CONFIRMED', 'CANCELLED'))");
        DB::statement("ALTER TABLE registrations ADD CONSTRAINT registrations_attendance_status_check CHECK (attendance_status IN ('NOT_RECORDED', 'PRESENT', 'ABSENT'))");
    }

    public function down(): void
    {
        Schema::dropIfExists('registrations');
    }
};
