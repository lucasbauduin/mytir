<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('competitions', function (Blueprint $table) {
            $table->id();
            $table->char('uuid', 36)->unique('competitions_uuid_unique');
            $table->string('name', 180);
            $table->foreignId('shooting_range_id')->constrained('shooting_ranges', indexName: 'competitions_shooting_range_id_foreign')->restrictOnDelete();
            $table->foreignId('sport_season_id')->constrained('sport_seasons', indexName: 'competitions_sport_season_id_foreign')->restrictOnDelete();
            $table->date('start_date');
            $table->date('end_date');
            $table->text('description')->nullable();
            $table->string('status', 40)->default('DRAFT');
            $table->timestamp('archived_at')->nullable();
            $table->foreignId('created_by')->constrained('users', indexName: 'competitions_created_by_foreign')->restrictOnDelete();
            $table->timestamps();

            $table->index('status', 'competitions_status_index');
            $table->index('start_date', 'competitions_start_date_index');
            $table->index(['sport_season_id', 'start_date'], 'competitions_season_start_index');
        });

        DB::statement('ALTER TABLE competitions ADD CONSTRAINT competitions_dates_check CHECK (start_date <= end_date)');
        DB::statement("ALTER TABLE competitions ADD CONSTRAINT competitions_status_check CHECK (status IN ('DRAFT','PUBLISHED','REGISTRATIONS_OPEN','REGISTRATIONS_CLOSED','FINISHED','CANCELLED'))");

        Schema::create('competition_disciplines', function (Blueprint $table) {
            $table->id();
            $table->char('uuid', 36)->unique('competition_disciplines_uuid_unique');
            $table->foreignId('competition_id')->constrained('competitions', indexName: 'competition_disciplines_competition_id_foreign')->restrictOnDelete();
            $table->foreignId('discipline_id')->constrained('disciplines', indexName: 'competition_disciplines_discipline_id_foreign')->restrictOnDelete();
            $table->timestamps();

            $table->unique(['competition_id', 'discipline_id'], 'competition_disciplines_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('competition_disciplines');
        Schema::dropIfExists('competitions');
    }
};
