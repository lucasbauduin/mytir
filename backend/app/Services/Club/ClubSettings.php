<?php

namespace App\Services\Club;

use App\Models\ClubSetting;

/** Accès en lecture, mémorisé par requête, aux paramètres du club (ex. futurs e-mails de la Phase 8). */
class ClubSettings
{
    private ?ClubSetting $current = null;

    public function current(): ClubSetting
    {
        return $this->current ??= ClubSetting::instance();
    }

    public function forget(): void
    {
        $this->current = null;
    }
}
