<?php

namespace App\Actions\Account;

use App\Models\User;
use Illuminate\Support\Facades\DB;

class RevokeAccountSessions
{
    /** Révoque côté serveur toutes les sessions d'un compte. */
    public function forUser(User $user): int
    {
        return DB::table('sessions')->where('user_id', $user->id)->delete();
    }
}
