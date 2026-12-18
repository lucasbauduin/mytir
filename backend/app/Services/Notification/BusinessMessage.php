<?php

namespace App\Services\Notification;

/** Texte français commun à la notification interne et à l'e-mail d'un événement métier. */
final class BusinessMessage
{
    public function __construct(
        public readonly string $title,
        public readonly string $body,
        public readonly string $link,
        public readonly string $buttonLabel,
    ) {}
}
