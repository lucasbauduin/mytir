<?php

namespace App\Services\Competition;

use App\Contracts\CompetitionCancellationHandler;
use App\Contracts\CompetitionCompletionInspector;
use App\Contracts\CompetitionHistoryInspector;
use App\Models\Competition;

/** Implémentation neutre tant que séries, inscriptions, présences et résultats n'existent pas. */
class NoCompetitionExtensions implements CompetitionCancellationHandler, CompetitionCompletionInspector, CompetitionHistoryInspector
{
    public function cancel(Competition $competition): void {}

    public function canFinish(Competition $competition): bool
    {
        return true;
    }

    public function hasHistory(Competition $competition): bool
    {
        return false;
    }
}
