<?php

namespace App\Services\Notification;

use App\Enums\EmailType;
use App\Enums\ReminderType;
use App\Enums\Role;
use App\Enums\UserStatus;
use App\Models\Competition;
use App\Models\Registration;
use App\Models\User;
use App\Services\Mail\EmailOutbox;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Notifications internes et e-mails métier du lot C (REGLES_METIER §10) : un message par destinataire et par événement,
 * uniquement vers des comptes actifs. À appeler dans la transaction métier : la notification et le journal d'e-mail
 * suivent l'opération, l'envoi part après validation. Un échec ici est rapporté sans jamais annuler l'opération.
 */
class BusinessNotifier
{
    public function __construct(
        private readonly InternalNotifier $notifier,
        private readonly EmailOutbox $outbox,
        private readonly BusinessMessages $messages,
    ) {}

    /** Inscription créée par la gestion pour un compétiteur ; une auto-inscription n'est jamais notifiée. */
    public function registrationCreated(Registration $registration, User $actor): void
    {
        if ($actor->id === $registration->user_id) {
            return;
        }
        $this->guard(function () use ($registration) {
            $registration->loadMissing('user', 'series.competitionDiscipline.competition', 'series.competitionDiscipline.discipline');
            $this->send($registration->user, EmailType::RegistrationCreatedByManagement, $this->messages->createdByManagement($registration), ['registration_id' => $registration->id]);
        });
    }

    /** Annulation par le compétiteur : toute la direction (hors auteur) ; par la gestion : le compétiteur. */
    public function registrationCancelled(Registration $registration, User $actor): void
    {
        $this->guard(function () use ($registration, $actor) {
            $registration->loadMissing('user', 'series.competitionDiscipline.competition', 'series.competitionDiscipline.discipline');
            $refs = ['registration_id' => $registration->id];
            if ($actor->id === $registration->user_id) {
                $message = $this->messages->cancelledByCompetitor($registration);
                foreach ($this->managers($actor) as $manager) {
                    $this->send($manager, EmailType::RegistrationCancelledByCompetitor, $message, $refs);
                }

                return;
            }
            $this->send($registration->user, EmailType::RegistrationCancelledByManagement, $this->messages->cancelledByManagement($registration), $refs);
        });
    }

    public function seriesChanged(Registration $new): void
    {
        $this->guard(function () use ($new) {
            $new->loadMissing('user', 'series.competitionDiscipline.competition', 'series.competitionDiscipline.discipline');
            $this->send($new->user, EmailType::RegistrationSeriesChanged, $this->messages->seriesChanged($new), ['registration_id' => $new->id]);
        });
    }

    /** @param  Collection<int, Registration>  $cancelled  inscriptions annulées du fait de l'annulation de la série */
    public function seriesCancelled(Collection $cancelled): void
    {
        $this->guard(function () use ($cancelled) {
            foreach ($cancelled as $registration) {
                $registration->loadMissing('user', 'series.competitionDiscipline.competition', 'series.competitionDiscipline.discipline');
                $this->send($registration->user, EmailType::SeriesCancelled, $this->messages->seriesCancelled($registration), ['registration_id' => $registration->id]);
            }
        });
    }

    /** @param  Collection<int, Registration>  $cancelled  inscriptions annulées du fait de l'annulation de la compétition */
    public function competitionCancelled(Competition $competition, Collection $cancelled): void
    {
        $this->guard(function () use ($competition, $cancelled) {
            $cancelled->loadMissing('user')->pluck('user')->unique('id')->each(function (User $user) use ($competition) {
                $message = $this->messages->competitionCancelled($user, $competition->id);
                if ($message !== null) {
                    $this->send($user, EmailType::CompetitionCancelled, $message, ['competition_id' => $competition->id]);
                }
            });
        });
    }

    /** Désactivation d'un compétiteur (§1.4 point 4) : un message par désactivation vers la direction, hors auteur. */
    public function competitorDeactivated(User $competitor, User $actor, int $cancelledCount): void
    {
        $this->guard(function () use ($competitor, $actor, $cancelledCount) {
            $message = $this->messages->competitorDeactivated($competitor->id, $cancelledCount);
            foreach ($this->managers($actor) as $manager) {
                $this->send($manager, EmailType::CompetitorDeactivated, $message, ['subject_user_id' => $competitor->id, 'cancelled_count' => $cancelledCount]);
            }
        });
    }

    /**
     * Rappel de série (lot D). Volontairement sans point de sauvegarde : l'appelant (ReminderDispatcher) annule
     * sa ligne de suivi si la notification échoue, afin que le rappel soit retenté.
     */
    public function reminder(Registration $registration, ReminderType $type): void
    {
        $registration->loadMissing('user', 'series.competitionDiscipline.competition', 'series.competitionDiscipline.discipline');
        $this->send($registration->user, $type->emailType(), $this->messages->reminder($registration, $type), ['registration_id' => $registration->id]);
    }

    /** @return Collection<int, User> */
    private function managers(User $author): Collection
    {
        return User::query()->where('role', Role::SportsManagement)->where('status', UserStatus::Active)
            ->where('id', '!=', $author->id)->orderBy('id')->get();
    }

    /** @param  array<string, int>  $references */
    private function send(User $recipient, EmailType $type, BusinessMessage $message, array $references): void
    {
        if (! $recipient->isActive()) {
            return;
        }
        $this->notifier->notify($recipient, $type->value, $message->title, $message->body, $message->link);
        $this->outbox->enqueue($type, $recipient->email, $recipient, [...$references, 'user_id' => $recipient->id], $references);
    }

    /** Un point de sauvegarde isole l'échec : l'opération métier englobante n'est jamais annulée. */
    private function guard(callable $work): void
    {
        try {
            DB::transaction($work);
        } catch (Throwable $e) {
            report(new \RuntimeException('Notification métier impossible : '.$e::class));
        }
    }
}
