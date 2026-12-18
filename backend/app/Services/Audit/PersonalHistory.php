<?php

namespace App\Services\Audit;

use App\Enums\RegistrationCancellationReason;
use App\Models\AuditLog;
use App\Models\Series;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/** Règles de la vue personnelle « Mon historique » (REGLES_METIER §13) : actions retenues et origine affichée. */
class PersonalHistory
{
    public const ORIGIN_COMPETITOR = 'COMPETITOR';

    public const ORIGIN_SPORTS_MANAGEMENT = 'SPORTS_MANAGEMENT';

    public const ORIGIN_SYSTEM = 'SYSTEM';

    /** Liste blanche : présences, comptes et corrections exceptionnelles n'y figurent pas. */
    public const TYPES = [
        'REGISTRATION_CREATED' => 'Inscription confirmée',
        'REGISTRATION_SERIES_CHANGED' => 'Changement de série',
        'REGISTRATION_CANCELLED' => 'Inscription annulée',
        'RESULT_RECORDED' => 'Résultat saisi',
        'RESULT_CORRECTED' => 'Résultat corrigé',
    ];

    public const ORIGINS = [
        self::ORIGIN_COMPETITOR => 'Vous',
        self::ORIGIN_SPORTS_MANAGEMENT => 'Gestion sportive',
        self::ORIGIN_SYSTEM => 'Système',
    ];

    private const REASONS = [
        'USER_REQUEST' => 'À votre demande',
        'MANAGEMENT_REQUEST' => 'À la demande de la gestion sportive',
        'SERIES_CANCELLED' => 'Série annulée',
        'COMPETITION_CANCELLED' => 'Compétition annulée',
    ];

    /** @return list<string> */
    public static function actions(): array
    {
        return array_keys(self::TYPES);
    }

    /** @return Builder<AuditLog> */
    public static function query(int $userId): Builder
    {
        return AuditLog::query()->where('subject_user_id', $userId)->whereIn('action', self::actions());
    }

    /** Charge en une requête le contexte (série, compétition, discipline) d'un lot d'entrées. @param Collection<int, AuditLog> $logs */
    public static function loadSeries(Collection $logs): void
    {
        $uuids = $logs->map(fn (AuditLog $log) => $log->new_values['series_id'] ?? null)->filter()->unique()->all();
        $series = Series::query()->whereIn('uuid', $uuids)->with('competitionDiscipline.competition', 'competitionDiscipline.discipline')->get()->keyBy('uuid');
        $logs->each(fn (AuditLog $log) => $log->setRelation('historySeries', $series->get($log->new_values['series_id'] ?? '')));
    }

    /** L'identité du gestionnaire n'est jamais exposée : seule l'origine est déduite. */
    public static function origin(AuditLog $log): string
    {
        if ($log->actor_id !== null && $log->actor_id === $log->subject_user_id) {
            return self::ORIGIN_COMPETITOR;
        }
        if ($log->actor_id === null || self::isAutomatic($log)) {
            return self::ORIGIN_SYSTEM;
        }

        return self::ORIGIN_SPORTS_MANAGEMENT;
    }

    /** Précision affichée pour une annulation (motif), sinon null. */
    public static function detail(AuditLog $log): ?string
    {
        if ($log->action !== 'REGISTRATION_CANCELLED') {
            return null;
        }
        if (self::isDeactivation($log)) {
            return 'Désactivation de votre compte';
        }

        return self::REASONS[$log->new_values['reason'] ?? ''] ?? null;
    }

    private static function isAutomatic(AuditLog $log): bool
    {
        $new = $log->new_values ?? [];
        if (($new['automatic'] ?? false) === true) {
            return true;
        }
        $reason = RegistrationCancellationReason::tryFrom($new['reason'] ?? '');

        return $reason?->origin() === self::ORIGIN_SYSTEM || self::isDeactivation($log);
    }

    /** Annulation en cascade d'une désactivation de compte (description commune aux anciennes et nouvelles entrées). */
    private static function isDeactivation(AuditLog $log): bool
    {
        return $log->action === 'REGISTRATION_CANCELLED'
            && str_contains($log->description, 'du fait de la désactivation du compétiteur');
    }
}
