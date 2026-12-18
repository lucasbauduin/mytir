<?php

namespace App\Actions\Account;

use App\Exceptions\InvalidPasswordResetException;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;

class ResetPassword
{
    /** @throws InvalidPasswordResetException */
    public function __invoke(string $email, string $token, string $password): void
    {
        $user = User::where('email', $email)->first();

        if ($user === null || ! $user->isActive()) {
            throw new InvalidPasswordResetException;
        }

        $status = DB::transaction(fn () => Password::broker()->reset(
            ['email' => $user->email, 'token' => $token, 'password' => $password],
            function (User $target, string $newPassword) {
                $target->update(['password' => $newPassword]);
                // Révoque toutes les sessions actives (driver de session `database`).
                DB::table('sessions')->where('user_id', $target->id)->delete();
            },
        ));

        if ($status !== Password::PASSWORD_RESET) {
            throw new InvalidPasswordResetException;
        }
    }
}
