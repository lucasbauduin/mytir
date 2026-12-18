<?php

namespace App\Actions\Profile;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class UpdateProfile
{
    /** @param array{last_name: string, first_name: string, phone: ?string} $data */
    public function __invoke(User $user, array $data): User
    {
        return DB::transaction(function () use ($user, $data) {
            $user = User::whereKey($user->id)->lockForUpdate()->firstOrFail();
            $user->fill($data);
            $changes = $user->getDirty();

            if ($changes !== []) {
                $old = array_intersect_key($user->getOriginal(), $changes);
                $user->save();

                AuditLog::create([
                    'actor_id' => $user->id,
                    'action' => 'PROFILE_UPDATED',
                    'entity_type' => 'user',
                    'entity_id' => $user->uuid,
                    'description' => 'Modification du profil par l\'utilisateur.',
                    'old_values' => $old,
                    'new_values' => $changes,
                ]);
            }

            return $user;
        });
    }
}
