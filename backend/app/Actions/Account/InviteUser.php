<?php

namespace App\Actions\Account;

use App\Enums\Role;
use App\Enums\UserStatus;
use App\Models\AuditLog;
use App\Models\User;
use App\Models\UserInvitation;
use App\Services\Account\AccountMailDispatcher;
use App\Services\Account\InvitationToken;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class InviteUser
{
    public function __construct(private readonly AccountMailDispatcher $mails) {}

    /**
     * Crée le compte INVITED, ou ré-invite un compte encore INVITED (mêmes compte, nouvelles données).
     * Les invitations précédentes non acceptées sont invalidées (expires_at = maintenant).
     *
     * @param  array<string, mixed>  $data  last_name, first_name, email, role, phone?, license_number?, birth_date?, sex?
     *
     * @throws ValidationException si l'adresse appartient à un compte ACTIVE ou DISABLED
     */
    public function __invoke(User $actor, array $data): User
    {
        $token = InvitationToken::generate();

        try {
            [$user, $invitation] = DB::transaction(function () use ($actor, $data, $token) {
                $attributes = [
                    'last_name' => $data['last_name'],
                    'first_name' => $data['first_name'],
                    'phone' => $data['phone'] ?? null,
                    'role' => $data['role'],
                    'license_number' => $data['license_number'] ?? null,
                    'birth_date' => $data['birth_date'] ?? null,
                    'sex' => $data['sex'] ?? null,
                ];

                $user = User::where('email', $data['email'])->lockForUpdate()->first();
                $reinvitation = $user !== null;

                if ($user !== null && $user->status !== UserStatus::Invited) {
                    throw $this->emailTaken();
                }

                if ($user === null) {
                    $user = User::create($attributes + ['email' => $data['email'], 'status' => UserStatus::Invited]);
                } else {
                    UserInvitation::where('user_id', $user->id)->whereNull('accepted_at')
                        ->where('expires_at', '>', now())->update(['expires_at' => now()]);
                    $user->update($attributes);
                }

                $invitation = UserInvitation::create([
                    'user_id' => $user->id,
                    'token_hash' => InvitationToken::hash($token),
                    'expires_at' => now()->addHours((int) config('account.invitation_ttl_hours')),
                    'created_by' => $actor->id,
                ]);

                AuditLog::create([
                    'actor_id' => $actor->id,
                    'action' => 'USER_INVITED',
                    'entity_type' => 'user',
                    'entity_id' => $user->uuid,
                    'description' => $reinvitation ? 'Nouvelle invitation d\'un compte invité.' : 'Invitation d\'un nouvel utilisateur.',
                    'new_values' => [
                        'role' => $user->role instanceof Role ? $user->role->value : $user->role,
                        'status' => UserStatus::Invited->value,
                        'reinvitation' => $reinvitation,
                        'expires_at' => $invitation->expires_at->toIso8601String(),
                    ],
                ]);

                $this->mails->invitation($invitation, $user, $token);

                return [$user, $invitation];
            });
        } catch (UniqueConstraintViolationException) {
            throw $this->emailTaken();
        }

        return $user;
    }

    private function emailTaken(): ValidationException
    {
        return ValidationException::withMessages(['email' => 'Cette adresse e-mail est déjà utilisée.']);
    }
}
