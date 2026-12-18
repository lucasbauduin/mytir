<?php

namespace App\Actions\Profile;

use App\Models\User;
use App\Services\Auth\PasswordConfirmer;
use Illuminate\Http\Request;

class ReauthenticateUser
{
    public function __construct(private readonly PasswordConfirmer $confirmer) {}

    public function __invoke(User $user, string $password, Request $request): void
    {
        $this->confirmer->confirm($user, $password, (string) $request->ip());
        $request->session()->put('reauthenticated_at', now()->timestamp);
    }
}
