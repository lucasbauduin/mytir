<?php

namespace App\Services\Season;

use App\Models\SeasonAgeCategory;
use App\Models\SportSeason;

/** Résultat du calcul : `computed` ou `not_computed` (raison : missing_data, no_season, no_matching_rule). */
final class AgeCategoryResult
{
    public function __construct(
        public readonly ?SeasonAgeCategory $rule,
        public readonly ?SportSeason $season,
        public readonly ?string $reason,
    ) {}

    public function isComputed(): bool
    {
        return $this->rule !== null;
    }
}
