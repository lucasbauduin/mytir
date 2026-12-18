<?php

namespace App\Models;

use App\Enums\Sex;
use Database\Factories\SeasonAgeCategoryFactory;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SeasonAgeCategory extends Model
{
    /** @use HasFactory<SeasonAgeCategoryFactory> */
    use HasFactory, HasUuids;

    protected $fillable = ['sport_season_id', 'age_category_id', 'code', 'sex', 'min_birth_date', 'max_birth_date'];

    protected function casts(): array
    {
        return ['sex' => Sex::class, 'min_birth_date' => 'date', 'max_birth_date' => 'date'];
    }

    public function uniqueIds(): array
    {
        return ['uuid'];
    }

    public function getRouteKeyName(): string
    {
        return 'uuid';
    }

    /** @return BelongsTo<SportSeason, $this> */
    public function season(): BelongsTo
    {
        return $this->belongsTo(SportSeason::class, 'sport_season_id');
    }

    /** @return BelongsTo<AgeCategory, $this> */
    public function category(): BelongsTo
    {
        return $this->belongsTo(AgeCategory::class, 'age_category_id');
    }
}
