<?php

namespace App\Services\Registration;

use App\Models\Registration;
use Illuminate\Database\Eloquent\Builder;

/** Filtres de REGLES_METIER §12, partagés par la liste de gestion et les exports pour rester cohérents. */
class RegistrationFilters
{
    /**
     * @param  Builder<Registration>  $query
     * @param  array<string, mixed>  $filters  clés : competition_id, discipline_id, series_id, last_name, first_name
     * @return Builder<Registration>
     */
    public static function apply(Builder $query, array $filters): Builder
    {
        $has = fn (string $key): bool => isset($filters[$key]) && $filters[$key] !== '';

        return $query
            ->when($has('series_id'), fn (Builder $q) => $q->whereHas('series', fn ($s) => $s->where('uuid', $filters['series_id'])))
            ->when($has('competition_id'), fn (Builder $q) => $q->whereHas('series.competitionDiscipline.competition', fn ($c) => $c->where('uuid', $filters['competition_id'])))
            ->when($has('discipline_id'), fn (Builder $q) => $q->whereHas('series.competitionDiscipline.discipline', fn ($d) => $d->where('uuid', $filters['discipline_id'])))
            ->when($has('last_name'), fn (Builder $q) => $q->whereHas('user', fn ($u) => $u->where('last_name', 'like', self::like((string) $filters['last_name']))))
            ->when($has('first_name'), fn (Builder $q) => $q->whereHas('user', fn ($u) => $u->where('first_name', 'like', self::like((string) $filters['first_name']))));
    }

    private static function like(string $value): string
    {
        return '%'.addcslashes(trim($value), '\\%_').'%';
    }
}
