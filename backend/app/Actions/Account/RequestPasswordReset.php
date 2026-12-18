<?php

namespace App\Actions\Account;

use App\Models\User;
use App\Services\Account\AccountMailDispatcher;
use Illuminate\Support\Facades\Password;

class RequestPasswordReset
{
    public function __construct(private readonly AccountMailDispatcher $mails) {}

    /** Ne signale jamais si le compte existe : seuls les comptes ACTIVE reçoivent un lien (la limitation du broker est silencieuse). */
    public function __invoke(string $email): void
    {
        $user = User::where('email', $email)->first();

        if ($user === null || ! $user->isActive()) {
            return;
        }

        Password::broker()->sendResetLink(
            ['email' => $user->email],
            fn (User $target, string $token) => $this->mails->passwordReset($target->id, $token),
        );
    }
}
