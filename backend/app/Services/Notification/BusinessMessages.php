<?php

namespace App\Services\Notification;

use App\Enums\EmailType;
use App\Enums\RegistrationCancellationReason;
use App\Enums\ReminderType;
use App\Models\Competition;
use App\Models\Registration;
use App\Models\Series;
use App\Models\User;
use App\Services\Reminder\ReminderEligibility;

/**
 * Construit les messages métier (REGLES_METIER §10) à partir des données courantes.
 * Utilisé à l'événement (notification interne) puis à l'envoi et à la relance (e-mail), sans charge utile stockée.
 */
class BusinessMessages
{
    /**
     * Retourne null si les données de référence ont disparu ou ne correspondent plus au type.
     *
     * @param  array{registration_id?: int|null, competition_id?: int|null, subject_user_id?: int|null, cancelled_count?: int|null}  $references
     */
    public function build(EmailType $type, User $recipient, array $references): ?BusinessMessage
    {
        $registration = isset($references['registration_id']) ? Registration::with('user', 'series.competitionDiscipline.competition', 'series.competitionDiscipline.discipline')->find($references['registration_id']) : null;

        return match ($type) {
            EmailType::RegistrationCreatedByManagement => $registration ? $this->createdByManagement($registration) : null,
            EmailType::RegistrationCancelledByCompetitor => $registration ? $this->cancelledByCompetitor($registration) : null,
            EmailType::RegistrationCancelledByManagement => $registration ? $this->cancelledByManagement($registration) : null,
            EmailType::RegistrationSeriesChanged => $registration ? $this->seriesChanged($registration) : null,
            EmailType::SeriesCancelled => $registration ? $this->seriesCancelled($registration) : null,
            EmailType::CompetitionCancelled => $this->competitionCancelled($recipient, $references['competition_id'] ?? null),
            EmailType::CompetitorDeactivated => $this->competitorDeactivated($references['subject_user_id'] ?? null, (int) ($references['cancelled_count'] ?? 0)),
            EmailType::Reminder7Days => $registration ? $this->reminderIfEligible($registration, ReminderType::SevenDays) : null,
            EmailType::Reminder48Hours => $registration ? $this->reminderIfEligible($registration, ReminderType::FortyEightHours) : null,
            EmailType::ReminderEveningBefore => $registration ? $this->reminderIfEligible($registration, ReminderType::EveningBefore) : null,
            default => null,
        };
    }

    public function reminder(Registration $registration, ReminderType $type): BusinessMessage
    {
        $when = match ($type) {
            ReminderType::SevenDays => 'dans 7 jours',
            ReminderType::FortyEightHours => 'dans 48 heures',
            ReminderType::EveningBefore => 'demain',
        };

        return new BusinessMessage(
            'Rappel : série '.$when,
            'Votre série a lieu '.$when.' : '.$this->describe($registration->series).'.',
            '/mes-inscriptions', 'Voir mes inscriptions',
        );
    }

    private function reminderIfEligible(Registration $registration, ReminderType $type): ?BusinessMessage
    {
        return app(ReminderEligibility::class)->isEligible($registration) ? $this->reminder($registration, $type) : null;
    }

    public function createdByManagement(Registration $registration): BusinessMessage
    {
        return new BusinessMessage(
            'Inscription enregistrée',
            'La gestion sportive vous a inscrit(e) : '.$this->describe($registration->series).'.',
            '/mes-inscriptions', 'Voir mes inscriptions',
        );
    }

    public function cancelledByCompetitor(Registration $registration): BusinessMessage
    {
        $at = $registration->cancelled_at?->timezone(config('app.timezone'))->format('d/m/Y à H:i');

        return new BusinessMessage(
            'Annulation d\'une inscription',
            $this->name($registration->user).' a annulé son inscription le '.$at.' : '.$this->describe($registration->series).'.',
            '/inscriptions', 'Voir les inscriptions',
        );
    }

    public function cancelledByManagement(Registration $registration): BusinessMessage
    {
        return new BusinessMessage(
            'Inscription annulée',
            'La gestion sportive a annulé votre inscription : '.$this->describe($registration->series).'.',
            '/mes-inscriptions', 'Voir mes inscriptions',
        );
    }

    public function seriesChanged(Registration $registration): BusinessMessage
    {
        $previous = $registration->previous_registration_id === null ? null
            : Registration::with('series.competitionDiscipline.competition', 'series.competitionDiscipline.discipline')->find($registration->previous_registration_id);
        $origin = $registration->created_by === $registration->user_id ? 'Votre changement de série est confirmé' : 'La gestion sportive a changé votre série';
        $body = $origin.' : '.$this->describe($registration->series).'.'
            .($previous ? ' Ancienne série : '.$this->slot($previous->series).'.' : '');

        return new BusinessMessage('Changement de série', $body, '/mes-inscriptions', 'Voir mes inscriptions');
    }

    public function seriesCancelled(Registration $registration): BusinessMessage
    {
        $competition = $registration->series->competitionDiscipline->competition;

        return new BusinessMessage(
            'Série annulée',
            'La série suivante a été annulée, votre inscription l\'est aussi : '.$this->describe($registration->series).'. D\'autres séries peuvent être disponibles dans la compétition.',
            '/competitions/'.$competition->uuid, 'Voir la compétition',
        );
    }

    public function competitionCancelled(User $recipient, ?int $competitionId): ?BusinessMessage
    {
        $competition = $competitionId === null ? null : Competition::find($competitionId);
        if ($competition === null) {
            return null;
        }
        $slots = Registration::query()
            ->where('user_id', $recipient->id)
            ->where('cancellation_reason', RegistrationCancellationReason::CompetitionCancelled->value)
            ->whereHas('series.competitionDiscipline', fn ($q) => $q->where('competition_id', $competition->id))
            ->with('series.competitionDiscipline.discipline')
            ->orderBy('id')->get()
            ->map(fn (Registration $r) => $r->series->competitionDiscipline->discipline->name.' — '.$this->slot($r->series));
        $body = 'La compétition « '.$competition->name.' » a été annulée.'
            .($slots->isEmpty() ? '' : ' Vos inscriptions annulées : '.$slots->implode(' ; ').'.');

        return new BusinessMessage('Compétition annulée', $body, '/competitions/'.$competition->uuid, 'Voir la compétition');
    }

    public function competitorDeactivated(?int $competitorId, int $cancelledCount): ?BusinessMessage
    {
        $competitor = $competitorId === null ? null : User::find($competitorId);
        if ($competitor === null) {
            return null;
        }
        $body = 'Le compte de '.$this->name($competitor).' a été désactivé ; '
            .($cancelledCount === 0 ? 'aucune inscription future n\'a été annulée.' : $cancelledCount.' inscription(s) future(s) annulée(s).');

        return new BusinessMessage('Compétiteur désactivé', $body, '/comptes/'.$competitor->uuid, 'Voir le compte');
    }

    private function describe(Series $series): string
    {
        $link = $series->competitionDiscipline;

        return $link->competition->name.' ('.$link->discipline->name.'), '.$this->slot($series);
    }

    private function slot(Series $series): string
    {
        return 'série du '.$series->date->format('d/m/Y').' de '.$series->startTime().' à '.$series->endTime();
    }

    private function name(User $user): string
    {
        return trim($user->first_name.' '.$user->last_name);
    }
}
