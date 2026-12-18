<?php

namespace App\Http\Resources;

use App\Models\LoginLog;
use App\Support\UserAgentLabel;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin LoginLog */
class LoginLogResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'event_type' => $this->event_type->value,
            'ip_address' => $this->ip_address,
            'user_agent' => $this->user_agent,
            'device_label' => UserAgentLabel::from($this->user_agent),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
