<?php

namespace App\Contracts;

use App\Models\Competition;

/** Point d'extension : séries et autres données historiques rattachées (Phase 5 et suivantes). */
interface CompetitionHistoryInspector
{
    public function hasHistory(Competition $competition): bool;
}
