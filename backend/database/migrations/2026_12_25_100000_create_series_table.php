<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('series', function (Blueprint $table) {
            $table->id();
            $table->char('uuid', 36)->unique('series_uuid_unique');
            $table->foreignId('competition_discipline_id')->constrained('competition_disciplines', indexName: 'series_competition_discipline_id_foreign')->restrictOnDelete();
            $table->date('date');
            $table->time('start_time');
            $table->time('end_time');
            $table->unsignedInteger('capacity');
            $table->boolean('is_cancelled')->default(false);
            $table->foreignId('created_by')->constrained('users', indexName: 'series_created_by_foreign')->restrictOnDelete();
            $table->timestamps();

            $table->index(['competition_discipline_id', 'date', 'start_time'], 'series_discipline_date_start_index');
        });

        DB::statement('ALTER TABLE series ADD CONSTRAINT series_capacity_check CHECK (capacity >= 1)');
        DB::statement('ALTER TABLE series ADD CONSTRAINT series_times_check CHECK (start_time < end_time)');
    }

    public function down(): void
    {
        Schema::dropIfExists('series');
    }
};
