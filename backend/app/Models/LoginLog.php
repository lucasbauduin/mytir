<?php

namespace App\Models;

use App\Enums\LoginEventType;
use Illuminate\Database\Eloquent\Model;

class LoginLog extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['user_id', 'email_attempted', 'ip_address', 'user_agent', 'event_type'];

    protected function casts(): array
    {
        return ['event_type' => LoginEventType::class];
    }
}
