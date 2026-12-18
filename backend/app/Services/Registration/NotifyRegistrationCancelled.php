<?php

namespace App\Services\Registration;

use App\Contracts\RegistrationCancelledHandler;
use App\Models\Registration;
use App\Models\User;
use App\Services\Notification\BusinessNotifier;

/** Notifie la gestion sportive (annulation par le compétiteur) ou le compétiteur (annulation par la gestion). */
class NotifyRegistrationCancelled implements RegistrationCancelledHandler
{
    public function __construct(private readonly BusinessNotifier $notifier) {}

    public function handle(Registration $registration, User $actor): void
    {
        $this->notifier->registrationCancelled($registration, $actor);
    }
}
