<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('results', function (Blueprint $table) {
            $table->id();
            $table->char('uuid', 36)->unique('results_uuid_unique');
            $table->foreignId('registration_id')->constrained('registrations', indexName: 'results_registration_id_foreign')->restrictOnDelete();
            $table->decimal('score', 8, 2);
            $table->foreignId('created_by')->constrained('users', indexName: 'results_created_by_foreign')->restrictOnDelete();
            $table->timestamps();

            $table->unique('registration_id', 'results_registration_id_unique');
        });

        DB::statement('ALTER TABLE results ADD CONSTRAINT results_score_check CHECK (score >= 0)');
    }

    public function down(): void
    {
        Schema::dropIfExists('results');
    }
};
