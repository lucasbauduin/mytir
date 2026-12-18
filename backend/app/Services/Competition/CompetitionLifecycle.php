<?php

namespace App\Services\Competition;

use App\Contracts\CompetitionCancellationHandler;
use App\Contracts\CompetitionCompletionInspector;
use App\Contracts\CompetitionHistoryInspector;
use App\Contracts\CompetitionRegistrationInspector;
use App\Enums\CompetitionStatus;
use App\Exceptions\DomainRuleException;
use App\Models\Competition;
use App\Models\CompetitionDiscipline;
use App\Models\User;
use App\Services\Audit\AuditTrail;
use Illuminate\Support\Facades\DB;

/**
 * Point d'entrée unique du cycle de vie d'une compétition (REGLES_METIER §5.2 à §5.5).
 * Chaque opération verrouille la compétition (FOR UPDATE) et relit son état dans la transaction.
 */
class CompetitionLifecycle
{
    public function __construct(
        private readonly CompetitionRegistrationInspector $registrations,
        private readonly CompetitionHistoryInspector $history,
        private readonly CompetitionCompletionInspector $completion,
        private readonly CompetitionCancellationHandler $cancellation,
        private readonly AuditTrail $audit,
    ) {}

    /** @throws DomainRuleException */
    public function transition(User $actor, Competition $target, CompetitionStatus $to): Competition
    {
        return DB::transaction(function () use ($actor, $target, $to) {
            $competition = $this->lock($target);
            $from = $competition->status;

            if (! $from->canTransitionTo($to)) {
                throw new DomainRuleException("Le passage de {$from->value} à {$to->value} n'est pas autorisé.", 'COMPETITION_TRANSITION_NOT_ALLOWED');
            }

            match (true) {
                $to === CompetitionStatus::Published => $this->assertPublishable($competition),
                $to === CompetitionStatus::Draft => $this->assertBackToDraft($competition),
                $to === CompetitionStatus::Finished => $this->assertFinishable($competition),
                $to === CompetitionStatus::Cancelled => $this->cancellation->cancel($actor, $competition),
                default => null,
            };

            $competition->status = $to;
            $competition->save();

            $action = match ($to) {
                CompetitionStatus::Published => 'COMPETITION_PUBLISHED',
                CompetitionStatus::Cancelled => 'COMPETITION_CANCELLED',
                default => 'COMPETITION_STATUS_CHANGED',
            };
            $this->audit->record(
                $actor, $action, 'competition', $competition->uuid, "Statut de la compétition : {$from->value} → {$to->value}.",
                ['status' => $from->value], ['status' => $to->value],
            );

            return $competition;
        });
    }

    /** @throws DomainRuleException */
    public function archive(User $actor, Competition $target): Competition
    {
        return DB::transaction(function () use ($actor, $target) {
            $competition = $this->lock($target);

            if (! $competition->status->isFinal()) {
                throw new DomainRuleException('Seule une compétition terminée ou annulée peut être archivée.', 'COMPETITION_ARCHIVE_NOT_ALLOWED');
            }
            if ($competition->archived_at !== null) {
                throw new DomainRuleException('Cette compétition est déjà archivée.', 'COMPETITION_ALREADY_ARCHIVED');
            }

            $competition->archived_at = now();
            $competition->save();
            $this->audit->record($actor, 'COMPETITION_ARCHIVED', 'competition', $competition->uuid, 'Archivage d\'une compétition.', ['archived' => false], ['archived' => true]);

            return $competition;
        });
    }

    /** @throws DomainRuleException */
    public function unarchive(User $actor, Competition $target): Competition
    {
        return DB::transaction(function () use ($actor, $target) {
            $competition = $this->lock($target);

            if ($competition->archived_at === null) {
                throw new DomainRuleException('Cette compétition n\'est pas archivée.', 'COMPETITION_NOT_ARCHIVED');
            }

            $competition->archived_at = null;
            $competition->save();
            $this->audit->record($actor, 'COMPETITION_UNARCHIVED', 'competition', $competition->uuid, 'Désarchivage d\'une compétition.', ['archived' => true], ['archived' => false]);

            return $competition;
        });
    }

    /** @throws DomainRuleException */
    public function delete(User $actor, Competition $target): void
    {
        DB::transaction(function () use ($actor, $target) {
            $competition = $this->lock($target);

            if ($competition->status !== CompetitionStatus::Draft || $this->registrations->hasRegistrations($competition) || $this->history->hasHistory($competition)) {
                throw new DomainRuleException('Seul un brouillon sans inscription ni donnée historique peut être supprimé.', 'COMPETITION_DELETE_NOT_ALLOWED');
            }

            $snapshot = ['name' => $competition->name, 'status' => $competition->status->value];
            CompetitionDiscipline::query()->where('competition_id', $competition->id)->delete();
            $competition->delete();
            $this->audit->record($actor, 'COMPETITION_DELETED', 'competition', $competition->uuid, 'Suppression d\'une compétition en brouillon.', $snapshot, null);
        });
    }

    private function lock(Competition $competition): Competition
    {
        return Competition::query()->whereKey($competition->id)->lockForUpdate()->firstOrFail();
    }

    private function assertPublishable(Competition $competition): void
    {
        if (! $competition->competitionDisciplines()->exists()) {
            throw new DomainRuleException('Une compétition doit comporter au moins une discipline pour être publiée.', 'COMPETITION_PUBLISH_REQUIRES_DISCIPLINE');
        }
    }

    private function assertBackToDraft(Competition $competition): void
    {
        if ($this->registrations->hasRegistrations($competition)) {
            throw new DomainRuleException('Le retour en brouillon est impossible : des inscriptions existent.', 'COMPETITION_DRAFT_HAS_REGISTRATIONS');
        }
    }

    private function assertFinishable(Competition $competition): void
    {
        $code = $this->completion->unmetCondition($competition);
        if ($code !== null) {
            throw new DomainRuleException(match ($code) {
                'COMPETITION_FINISH_ATTENDANCE_INCOMPLETE' => 'Toutes les inscriptions confirmées doivent avoir une présence PRESENT ou ABSENT.',
                'COMPETITION_FINISH_RESULT_MISSING' => 'Chaque présent doit avoir un résultat.',
                default => 'Les conditions de fin de compétition ne sont pas remplies.',
            }, $code);
        }
    }
}
