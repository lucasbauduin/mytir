<?php

namespace App\Actions\Registration;

use App\Contracts\RegistrationSeriesChangedHandler;
use App\Enums\RegistrationCancellationReason;
use App\Enums\RegistrationStatus;
use App\Exceptions\DomainRuleException;
use App\Models\Competition;
use App\Models\Registration;
use App\Models\Series;
use App\Models\User;
use App\Services\Audit\AuditTrail;
use App\Services\Registration\ExceptionalCorrection;
use App\Services\Registration\RegistrationCancellation;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/** Changement de série atomique, REGLES_METIER §7.4, §7.5 et §7.6. */
class ChangeRegistrationSeries
{
    public function __construct(
        private readonly RegistrationCancellation $cancellation,
        private readonly RegistrationSeriesChangedHandler $changed,
        private readonly ExceptionalCorrection $correction,
        private readonly AuditTrail $audit,
    ) {}

    /**
     * Ordre de verrouillage stable : compétition, séries (source et destination par id croissant),
     * compétiteur, puis inscription. Les contrôles sont lus après l'obtention des verrous ; en cas d'échec,
     * la transaction est annulée et rien n'est modifié.
     *
     * @throws DomainRuleException
     */
    public function __invoke(User $actor, Registration $target, Series $destination, ?string $justification = null): Registration
    {
        $competitionId = $target->series->competitionDiscipline->competition_id;
        if ($destination->competitionDiscipline->competition_id !== $competitionId) {
            throw new DomainRuleException('La nouvelle série doit appartenir à la même compétition.', 'REGISTRATION_CHANGE_DIFFERENT_COMPETITION');
        }

        [$new, $old] = DB::transaction(function () use ($actor, $target, $destination, $competitionId, $justification) {
            $competition = Competition::query()->whereKey($competitionId)->lockForUpdate()->firstOrFail();
            $locked = Series::query()->whereIn('id', [$target->series_id, $destination->id])->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $user = User::query()->whereKey($target->user_id)->lockForUpdate()->firstOrFail();
            $old = Registration::query()->whereKey($target->id)->lockForUpdate()->firstOrFail();
            $source = $locked[$old->series_id];
            $series = $locked[$destination->id];

            if ($old->status !== RegistrationStatus::Confirmed) {
                throw new DomainRuleException('Cette inscription est déjà annulée.', 'REGISTRATION_ALREADY_CANCELLED');
            }
            if (! $user->isActive()) {
                throw new DomainRuleException('Le compétiteur doit avoir un compte actif.', 'REGISTRATION_COMPETITOR_INACTIVE');
            }
            $corrected = $this->correction->resolve($competition, $actor, $justification);
            if ($series->id === $source->id) {
                throw new DomainRuleException('La nouvelle série doit être différente de la série actuelle.', 'REGISTRATION_CHANGE_SAME_SERIES');
            }
            if ($series->is_cancelled) {
                throw new DomainRuleException('Cette série est annulée.', 'REGISTRATION_SERIES_CANCELLED');
            }

            $confirmed = Registration::query()->where('series_id', $series->id)->where('status', RegistrationStatus::Confirmed->value);
            if ((clone $confirmed)->where('user_id', $user->id)->exists()) {
                throw new DomainRuleException('Le compétiteur est déjà inscrit à cette série.', 'REGISTRATION_DUPLICATE');
            }
            if ((clone $confirmed)->count() >= $series->capacity) {
                throw new DomainRuleException('La capacité de cette série est atteinte.', 'REGISTRATION_SERIES_FULL');
            }

            // L'inscription remplacée est ignorée : elle sera annulée dans la même transaction.
            $overlap = Registration::query()
                ->where('user_id', $user->id)
                ->where('id', '!=', $old->id)
                ->where('status', RegistrationStatus::Confirmed->value)
                ->whereHas('series', fn ($q) => $q->where('is_cancelled', false)
                    ->whereDate('date', $series->date->toDateString())
                    ->where('start_time', '<', $series->end_time)
                    ->where('end_time', '>', $series->start_time))
                ->exists();
            if ($overlap) {
                throw new DomainRuleException('Le compétiteur est déjà inscrit à une série qui chevauche celle-ci.', 'REGISTRATION_OVERLAP');
            }

            $byOwner = $actor->id === $old->user_id;
            $this->cancellation->cancel(
                $old, $actor,
                $byOwner ? RegistrationCancellationReason::UserRequest : RegistrationCancellationReason::ManagementRequest,
                null,
                'Annulation de l\'inscription remplacée lors d\'un changement de série.',
                audit: false,
            );

            $new = new Registration(['user_id' => $user->id, 'series_id' => $series->id, 'status' => RegistrationStatus::Confirmed->value]);
            $new->created_by = $actor->id;
            $new->previous_registration_id = $old->id;
            try {
                $new->save();
            } catch (QueryException $e) {
                if ($e->getCode() === '23000' && str_contains($e->getMessage(), 'registrations_one_confirmed_per_series')) {
                    throw new DomainRuleException('Le compétiteur est déjà inscrit à cette série.', 'REGISTRATION_DUPLICATE');
                }
                throw $e;
            }
            $new->refresh();

            $this->audit->record(
                $actor, 'REGISTRATION_SERIES_CHANGED', 'registration', $new->uuid,
                $byOwner ? 'Changement de série par le compétiteur.' : 'Changement de série par la gestion sportive.',
                ['registration_id' => $old->uuid, 'series_id' => $source->uuid, 'status' => RegistrationStatus::Confirmed->value],
                [
                    'registration_id' => $new->uuid, 'series_id' => $series->uuid, 'competitor_id' => $user->uuid,
                    'competition_id' => $competition->uuid, 'status' => RegistrationStatus::Confirmed->value,
                    'previous_registration_status' => RegistrationStatus::Cancelled->value, 'changed_by' => $actor->uuid,
                ],
                $user,
            );
            if ($corrected) {
                $this->correction->audit($actor, $new, $competition, 'CHANGE_SERIES', $justification, [
                    'competitor_id' => $user->uuid, 'previous_registration_id' => $old->uuid,
                    'previous_series_id' => $source->uuid, 'series_id' => $series->uuid,
                ]);
            }

            $this->changed->handle($new, $old, $actor);

            return [$new, $old];
        });

        return $new;
    }
}
