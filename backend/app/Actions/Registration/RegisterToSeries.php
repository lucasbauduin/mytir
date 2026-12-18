<?php

namespace App\Actions\Registration;

use App\Contracts\RegistrationCreatedHandler;
use App\Enums\RegistrationStatus;
use App\Enums\Role;
use App\Exceptions\DomainRuleException;
use App\Models\Competition;
use App\Models\Registration;
use App\Models\Series;
use App\Models\User;
use App\Services\Audit\AuditTrail;
use App\Services\Registration\ExceptionalCorrection;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/** Inscription à une série, REGLES_METIER §7.1, §7.2 et §7.6. */
class RegisterToSeries
{
    public function __construct(private readonly AuditTrail $audit, private readonly RegistrationCreatedHandler $created, private readonly ExceptionalCorrection $correction) {}

    /**
     * Ordre de verrouillage stable : compétition, série, compétiteur. Le verrou de série protège la capacité,
     * celui du compétiteur sérialise ses opérations de planning (chevauchements). Les contrôles sont lus après
     * l'obtention des verrous.
     *
     * @throws DomainRuleException
     */
    public function __invoke(User $actor, Series $target, User $competitor, ?string $justification = null): Registration
    {
        // Aucune lecture non verrouillante avant les verrous : sous REPEATABLE READ, le snapshot est pris à la
        // première lecture simple et les comptages ne verraient pas les inscriptions validées pendant l'attente.
        $competitionId = $target->competitionDiscipline->competition_id;

        $registration = DB::transaction(function () use ($actor, $target, $competitor, $competitionId, $justification) {
            $competition = Competition::query()->whereKey($competitionId)->lockForUpdate()->firstOrFail();
            $series = Series::query()->whereKey($target->id)->lockForUpdate()->firstOrFail();
            $user = User::query()->whereKey($competitor->id)->lockForUpdate()->firstOrFail();

            if ($user->role !== Role::Competitor) {
                throw new DomainRuleException('Seul un compte compétiteur peut être inscrit à une série.', 'REGISTRATION_USER_NOT_COMPETITOR');
            }
            if (! $user->isActive()) {
                throw new DomainRuleException('Le compétiteur doit avoir un compte actif.', 'REGISTRATION_COMPETITOR_INACTIVE');
            }
            $corrected = $this->correction->resolve($competition, $actor, $justification);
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

            // Séries consécutives admises (comparaisons strictes) ; les séries annulées sont ignorées.
            $overlap = Registration::query()
                ->where('user_id', $user->id)
                ->where('status', RegistrationStatus::Confirmed->value)
                ->whereHas('series', fn ($q) => $q->where('is_cancelled', false)
                    ->whereDate('date', $series->date->toDateString())
                    ->where('start_time', '<', $series->end_time)
                    ->where('end_time', '>', $series->start_time))
                ->exists();
            if ($overlap) {
                throw new DomainRuleException('Le compétiteur est déjà inscrit à une série qui chevauche celle-ci.', 'REGISTRATION_OVERLAP');
            }

            $registration = new Registration(['user_id' => $user->id, 'series_id' => $series->id, 'status' => RegistrationStatus::Confirmed->value]);
            $registration->created_by = $actor->id;

            try {
                $registration->save();
            } catch (QueryException $e) {
                if ($e->getCode() === '23000' && str_contains($e->getMessage(), 'registrations_one_confirmed_per_series')) {
                    throw new DomainRuleException('Le compétiteur est déjà inscrit à cette série.', 'REGISTRATION_DUPLICATE');
                }
                throw $e;
            }
            $registration->refresh();

            $this->audit->record(
                $actor, 'REGISTRATION_CREATED', 'registration', $registration->uuid,
                $actor->is($user) ? 'Inscription à une série.' : 'Inscription d\'un compétiteur à une série par la gestion sportive.',
                null,
                [
                    'competitor_id' => $user->uuid, 'series_id' => $series->uuid, 'competition_id' => $competition->uuid,
                    'status' => RegistrationStatus::Confirmed->value, 'created_by' => $actor->uuid,
                ],
                $user,
            );
            if ($corrected) {
                $this->correction->audit($actor, $registration, $competition, 'CREATE', $justification, ['competitor_id' => $user->uuid, 'series_id' => $series->uuid]);
            }

            $this->created->handle($registration, $actor);

            return $registration;
        });

        return $registration;
    }
}
