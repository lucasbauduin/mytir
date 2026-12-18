<?php

namespace App\Actions\Profile;

use App\Models\User;
use App\Services\Audit\AuditTrail;
use Illuminate\Support\Facades\DB;

class UpdateProfile
{
    public function __construct(private readonly AuditTrail $audit) {}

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

                $this->audit->record($user, 'PROFILE_UPDATED', 'user', $user->uuid, 'Modification du profil par l\'utilisateur.', $old, $changes);
            }

            return $user;
        });
    }
}
