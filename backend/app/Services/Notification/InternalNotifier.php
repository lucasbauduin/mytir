<?php

namespace App\Services\Notification;

use App\Models\User;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Str;

/**
 * Crée une notification interne persistée, destinée à un seul utilisateur.
 * À appeler dans la transaction métier pour que la notification suive l'opération (fiabilité).
 */
class InternalNotifier
{
    public function notify(User $recipient, string $type, string $title, string $message, ?string $link = null): DatabaseNotification
    {
        /** @var DatabaseNotification */
        return $recipient->notifications()->create([
            'id' => (string) Str::uuid7(),
            'type' => $type,
            'data' => array_filter(['title' => $title, 'message' => $message, 'link' => $link], fn ($v) => $v !== null),
        ]);
    }
}
