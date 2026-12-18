<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Database\Factories\SportSeasonFactory;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SportSeason extends Model
{
    /** @use HasFactory<SportSeasonFactory> */
    use HasFactory, HasUuids;

    protected $fillable = ['name', 'start_date', 'end_date', 'is_active'];

    protected function casts(): array
    {
        return ['start_date' => 'date', 'end_date' => 'date', 'is_active' => 'boolean'];
    }

    public function uniqueIds(): array
    {
        return ['uuid'];
    }

    public function getRouteKeyName(): string
    {
        return 'uuid';
    }

    /** @return HasMany<SeasonAgeCategory, $this> */
    public function categoryRules(): HasMany
    {
        return $this->hasMany(SeasonAgeCategory::class);
    }

    /** Une saison commencée (début <= date de référence, Europe/Paris) ou passée est figée. */
    public function hasStarted(?CarbonInterface $today = null): bool
    {
        return $this->start_date->lte($today ?? now()->startOfDay());
    }
}
