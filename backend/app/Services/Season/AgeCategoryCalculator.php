<?php

namespace App\Services\Season;

use App\Enums\Sex;
use App\Models\SeasonAgeCategory;
use App\Models\SportSeason;
use App\Models\User;
use Carbon\CarbonInterface;

class AgeCategoryCalculator
{
    public function __construct(private readonly SeasonResolver $seasons) {}

    /** Saison contenant aujourd'hui par défaut. */
    public function forUser(User $user, ?SportSeason $season = null): AgeCategoryResult
    {
        $season ??= $this->seasons->forDate(now());

        return $this->compute($user->birth_date, $user->sex, $season);
    }

    public function compute(?CarbonInterface $birthDate, ?Sex $sex, ?SportSeason $season): AgeCategoryResult
    {
        if ($season === null) {
            return new AgeCategoryResult(null, null, 'no_season');
        }

        if ($birthDate === null || $sex === null) {
            return new AgeCategoryResult(null, $season, 'missing_data');
        }

        $day = $birthDate->toDateString();
        $rule = SeasonAgeCategory::query()
            ->with('category')
            ->where('sport_season_id', $season->id)
            ->where('sex', $sex->value)
            ->where(fn ($q) => $q->whereNull('min_birth_date')->orWhere('min_birth_date', '<=', $day))
            ->where(fn ($q) => $q->whereNull('max_birth_date')->orWhere('max_birth_date', '>=', $day))
            ->orderBy('id')
            ->first();

        return new AgeCategoryResult($rule, $season, $rule ? null : 'no_matching_rule');
    }
}
