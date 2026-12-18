<?php

namespace App\Models;

use App\Enums\Role;
use App\Enums\Sex;
use App\Enums\UserStatus;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, HasUuids, Notifiable;

    protected $hidden = ['id', 'password', 'remember_token'];

    protected $fillable = [
        'last_name',
        'first_name',
        'email',
        'password',
        'phone',
        'license_number',
        'birth_date',
        'sex',
        'role',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'password' => 'hashed',
            'birth_date' => 'date',
            'sex' => Sex::class,
            'role' => Role::class,
            'status' => UserStatus::class,
            'email_verified_at' => 'datetime',
        ];
    }

    protected function email(): Attribute
    {
        return Attribute::set(fn (string $value) => mb_strtolower(trim($value)));
    }

    public function uniqueIds(): array
    {
        return ['uuid'];
    }

    public function getRouteKeyName(): string
    {
        return 'uuid';
    }

    /** @return HasMany<EmailChangeRequest, $this> */
    public function emailChangeRequests(): HasMany
    {
        return $this->hasMany(EmailChangeRequest::class);
    }

    public function pendingEmailChange(): ?EmailChangeRequest
    {
        return $this->emailChangeRequests()->whereNull('consumed_at')->whereNull('cancelled_at')
            ->where('expires_at', '>', now())->latest('id')->first();
    }

    public function isSportsManagement(): bool
    {
        return $this->role === Role::SportsManagement;
    }

    public function isActive(): bool
    {
        return $this->status === UserStatus::Active;
    }
}
