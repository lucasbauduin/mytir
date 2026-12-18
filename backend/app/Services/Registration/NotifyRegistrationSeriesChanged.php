<?php

namespace App\Services\Registration;

use App\Contracts\RegistrationSeriesChangedHandler;
use App\Models\Registration;
use App\Models\User;
use App\Services\Notification\BusinessNotifier;

/** Confirme au compétiteur un changement de série, qu'il soit fait par lui ou par la gestion sportive. */
class NotifyRegistrationSeriesChanged implements RegistrationSeriesChangedHandler
{
    public function __construct(private readonly BusinessNotifier $notifier) {}

    public function handle(Registration $registration, Registration $previous, User $actor): void
    {
        $this->notifier->seriesChanged($registration);
    }
}
