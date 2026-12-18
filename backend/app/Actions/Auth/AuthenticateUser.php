<?php

namespace App\Actions\Auth;

use App\Enums\LoginEventType;
use App\Exceptions\TooManyLoginAttemptsException;
use App\Models\User;
use App\Services\Auth\LoginLogger;
use App\Services\Auth\LoginThrottle;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class AuthenticateUser
{
    public function __construct(
        private readonly LoginThrottle $throttle,
        private readonly LoginLogger $logger,
    ) {}

    /**
     * @throws TooManyLoginAttemptsException
     * @throws ValidationException identifiants invalides, compte invité ou désactivé (réponse volontairement identique)
     */
    public function __invoke(string $email, string $password, string $ip, ?string $userAgent): User
    {
        $email = mb_strtolower(trim($email));

        $retryAfter = $this->throttle->retryAfter($email, $ip);
        if ($retryAfter > 0) {
            $this->logger->record(LoginEventType::Failure, $email, $ip, $userAgent, User::where('email', $email)->first());

            throw new TooManyLoginAttemptsException($retryAfter);
        }

        $user = User::where('email', $email)->first();

        // Vérification factice pour un temps de réponse comparable si le compte n'existe pas.
        $passwordMatches = Hash::check($password, $user?->password ?? Hash::make(bin2hex(random_bytes(8))));

        if ($user === null || $user->password === null || ! $passwordMatches || ! $user->status->canAuthenticate()) {
            $this->throttle->recordFailure($email, $ip);
            $this->logger->record(LoginEventType::Failure, $email, $ip, $userAgent, $user);

            throw ValidationException::withMessages(['email' => 'Identifiants incorrects.']);
        }

        $this->throttle->clearAccount($email);
        $this->logger->record(LoginEventType::Success, $email, $ip, $userAgent, $user);

        return $user;
    }
}
