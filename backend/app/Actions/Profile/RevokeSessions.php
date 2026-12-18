<?php

namespace App\Actions\Profile;

use App\Models\User;
use App\Services\Account\SessionHandle;
use Illuminate\Support\Facades\DB;

class RevokeSessions
{
    /** Révoque une session du compte ; retourne false si elle n'existe pas ou n'appartient pas à l'utilisateur. */
    public function one(User $user, string $handle, string $currentSessionId): bool
    {
        $ids = DB::table('sessions')->where('user_id', $user->id)->pluck('id')
            ->filter(fn (string $id) => $id !== $currentSessionId && hash_equals(SessionHandle::for($id), $handle));

        if ($ids->isEmpty()) {
            return false;
        }

        DB::table('sessions')->where('user_id', $user->id)->whereIn('id', $ids->all())->delete();

        return true;
    }

    public function others(User $user, string $currentSessionId): int
    {
        return DB::table('sessions')->where('user_id', $user->id)->where('id', '!=', $currentSessionId)->delete();
    }
}
