<?php

namespace App\Services\Season;

use App\Models\SportSeason;
use Carbon\CarbonInterface;
use Illuminate\Validation\ValidationException;

class SeasonOverlapGuard
{
    /**
     * Verrouille toutes les saisons (y compris l'intervalle suivant) pour sérialiser les écritures.
     * À appeler dans une transaction.
     */
    public function lock(): void
    {
        SportSeason::query()->orderBy('id')->lockForUpdate()->get(['id']);
    }

    /** Bornes inclusives : deux saisons se chevauchent dès qu'elles partagent un jour. */
    public function assertNoOverlap(CarbonInterface $start, CarbonInterface $end, ?int $ignoreId = null): void
    {
        $overlap = SportSeason::query()
            ->when($ignoreId, fn ($q) => $q->where('id', '!=', $ignoreId))
            ->where('start_date', '<=', $end->toDateString())
            ->where('end_date', '>=', $start->toDateString())
            ->exists();

        if ($overlap) {
            throw ValidationException::withMessages(['start_date' => 'Cette période chevauche une autre saison.']);
        }
    }
}
