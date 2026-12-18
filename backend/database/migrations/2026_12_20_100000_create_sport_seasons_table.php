<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sport_seasons', function (Blueprint $table) {
            $table->id();
            $table->char('uuid', 36)->unique('sport_seasons_uuid_unique');
            $table->string('name', 80)->unique('sport_seasons_name_unique');
            $table->date('start_date');
            $table->date('end_date');
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index(['start_date', 'end_date'], 'sport_seasons_period_index');
        });
        DB::statement('ALTER TABLE sport_seasons ADD CONSTRAINT sport_seasons_period_check CHECK (start_date <= end_date)');

        Schema::create('age_categories', function (Blueprint $table) {
            $table->id();
            $table->char('uuid', 36)->unique('age_categories_uuid_unique');
            $table->string('name', 100)->unique('age_categories_name_unique');
            $table->timestamps();
        });

        Schema::create('season_age_categories', function (Blueprint $table) {
            $table->id();
            $table->char('uuid', 36)->unique('season_age_categories_uuid_unique');
            $table->unsignedBigInteger('sport_season_id');
            $table->unsignedBigInteger('age_category_id');
            $table->string('code', 20);
            $table->string('sex', 20);
            $table->date('min_birth_date')->nullable();
            $table->date('max_birth_date')->nullable();
            $table->timestamps();

            $table->unique(['sport_season_id', 'sex', 'code'], 'season_age_categories_season_sex_code_unique');
            $table->index(['sport_season_id', 'sex', 'min_birth_date', 'max_birth_date'], 'season_age_categories_lookup_index');
            $table->foreign('sport_season_id', 'season_age_categories_season_foreign')
                ->references('id')->on('sport_seasons')->restrictOnDelete();
            $table->foreign('age_category_id', 'season_age_categories_category_foreign')
                ->references('id')->on('age_categories')->restrictOnDelete();
        });
        DB::statement('ALTER TABLE season_age_categories ADD CONSTRAINT season_age_categories_range_check CHECK (min_birth_date IS NULL OR max_birth_date IS NULL OR min_birth_date <= max_birth_date)');
    }

    public function down(): void
    {
        Schema::dropIfExists('season_age_categories');
        Schema::dropIfExists('age_categories');
        Schema::dropIfExists('sport_seasons');
    }
};
