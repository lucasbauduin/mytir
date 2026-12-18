<?php

namespace App\Services\Registration;

use App\Contracts\RegistrationCreatedHandler;
use App\Models\Registration;
use App\Models\User;
use App\Services\Notification\BusinessNotifier;

/** Notifie le compétiteur d'une inscription créée par la gestion sportive (dans la transaction d'inscription). */
class NotifyRegistrationCreated implements RegistrationCreatedHandler
{
    public function __construct(private readonly BusinessNotifier $notifier) {}

    public function handle(Registration $registration, User $actor): void
    {
        $this->notifier->registrationCreated($registration, $actor);
    }
}
