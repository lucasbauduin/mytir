<?php

namespace App\Services\Competition;

use App\Contracts\CompetitionRegistrationInspector;
use App\Enums\CompetitionStatus;
use App\Exceptions\DomainRuleException;
use App\Models\Competition;

/**
 * Modifiabilité d'une compétition selon son statut (décision validée, Phase 4 lot A) :
 * tout en brouillon ; ensuite nom, description et stand ; dates et disciplines seulement en
 * brouillon ou publié sans inscription ; plus rien en FINISHED / CANCELLED.
 */
class CompetitionEditRules
{
    public function __construct(private readonly CompetitionRegistrationInspector $registrations) {}

    public function canEditDescriptive(Competition $competition): bool
    {
        return ! $competition->status->isFinal();
    }

    public function canEditPlanning(Competition $competition): bool
    {
        return match ($competition->status) {
            CompetitionStatus::Draft => true,
            CompetitionStatus::Published => ! $this->registrations->hasRegistrations($competition),
            default => false,
        };
    }

    /** @throws DomainRuleException */
    public function assertDescriptiveEditable(Competition $competition): void
    {
        if (! $this->canEditDescriptive($competition)) {
            throw new DomainRuleException('Cette compétition n\'est plus modifiable.', 'COMPETITION_NOT_EDITABLE');
        }
    }

    /** @throws DomainRuleException */
    public function assertDatesEditable(Competition $competition): void
    {
        $this->assertDescriptiveEditable($competition);

        if (! $this->canEditPlanning($competition)) {
            throw new DomainRuleException('Les dates ne sont plus modifiables à ce stade de la compétition.', 'COMPETITION_DATES_LOCKED');
        }
    }

    /** @throws DomainRuleException */
    public function assertDisciplinesEditable(Competition $competition): void
    {
        $this->assertDescriptiveEditable($competition);

        if (! $this->canEditPlanning($competition)) {
            throw new DomainRuleException('Les disciplines ne sont plus modifiables à ce stade de la compétition.', 'COMPETITION_DISCIPLINES_LOCKED');
        }
    }
}
