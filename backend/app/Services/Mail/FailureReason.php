<?php

namespace App\Services\Mail;

use Throwable;

/** Motif d'échec persistable : classe + message, sans URL, jeton ni longue chaîne opaque. */
class FailureReason
{
    private const MAX_LENGTH = 500;

    public static function from(Throwable $e): string
    {
        $message = preg_replace('~[a-z][a-z0-9+.-]*://\S+~i', '[url]', $e->getMessage()) ?? '';
        $message = preg_replace('~[A-Za-z0-9_\-+/=]{32,}~', '[masqué]', $message) ?? '';
        $reason = class_basename($e).($message !== '' ? ' : '.trim($message) : '');

        return mb_substr($reason, 0, self::MAX_LENGTH);
    }
}
