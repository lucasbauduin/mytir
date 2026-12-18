<?php

namespace App\Services\Auth;

use App\Exceptions\TooManyLoginAttemptsException;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

/** Vérifie le mot de passe d'un utilisateur déjà authentifié, avec la même limitation progressive que la connexion. */
class PasswordConfirmer
{
    public function __construct(private readonly LoginThrottle $throttle) {}

    /**
     * @throws TooManyLoginAttemptsException
     * @throws ValidationException
     */
    public function confirm(User $user, string $password, string $ip, string $field = 'password'): void
    {
        $retryAfter = $this->throttle->retryAfter($user->email, $ip);
        if ($retryAfter > 0) {
            throw new TooManyLoginAttemptsException($retryAfter);
        }

        if ($user->password === null || ! Hash::check($password, $user->password)) {
            $this->throttle->recordFailure($user->email, $ip);

            throw ValidationException::withMessages([$field => 'Mot de passe incorrect.']);
        }
    }
}
