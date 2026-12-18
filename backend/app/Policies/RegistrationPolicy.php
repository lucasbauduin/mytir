<?php

namespace App\Policies;

use App\Models\Registration;
use App\Models\User;

class RegistrationPolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->isSportsManagement();
    }

    /** Le compétiteur s'inscrit lui-même ; la gestion sportive inscrit un compétiteur. */
    public function create(User $actor, User $competitor): bool
    {
        return $actor->isSportsManagement() || $actor->is($competitor);
    }

    /** Le compétiteur annule la sienne ; la gestion sportive annule celle d'un compétiteur. */
    public function cancel(User $actor, Registration $registration): bool
    {
        return $actor->isSportsManagement() || $registration->user_id === $actor->id;
    }

    /** Le compétiteur change la sienne ; la gestion sportive change celle d'un compétiteur. */
    public function change(User $actor, Registration $registration): bool
    {
        return $this->cancel($actor, $registration);
    }

    public function view(User $actor, Registration $registration): bool
    {
        return $actor->isSportsManagement() || $registration->user_id === $actor->id;
    }
}
