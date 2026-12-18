<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Table posée au lot A ; la logique d'invitation arrive au lot B. */
class UserInvitation extends Model
{
    protected $fillable = ['user_id', 'token_hash', 'expires_at', 'accepted_at', 'created_by'];

    protected $hidden = ['token_hash'];

    protected function casts(): array
    {
        return ['expires_at' => 'datetime', 'accepted_at' => 'datetime'];
    }
}
