<?php

namespace App\Services\Audit;

/** Masque toute valeur dont la clé évoque un mot de passe, un jeton ou un secret. */
class SensitiveValueRedactor
{
    public const MASK = '[REDACTED]';

    private const PATTERN = '/pass(word|wd)|token|secret|api[_-]?key|authorization|credential/i';

    /**
     * @param  array<array-key, mixed>|null  $values
     * @return array<array-key, mixed>|null
     */
    public static function redact(?array $values): ?array
    {
        if ($values === null) {
            return null;
        }

        foreach ($values as $key => $value) {
            if (is_string($key) && preg_match(self::PATTERN, $key) === 1) {
                $values[$key] = self::MASK;
            } elseif (is_array($value)) {
                $values[$key] = self::redact($value);
            }
        }

        return $values;
    }
}
