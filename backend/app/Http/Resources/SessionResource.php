<?php

namespace App\Http\Resources;

use App\Services\Account\SessionHandle;
use App\Support\UserAgentLabel;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @property object{id: string, ip_address: ?string, user_agent: ?string, last_activity: int} $resource */
class SessionResource extends JsonResource
{
    public static $wrap = 'data';

    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => SessionHandle::for($this->resource->id),
            'current' => $this->resource->id === $request->session()->getId(),
            'ip_address' => $this->resource->ip_address,
            'user_agent' => $this->resource->user_agent,
            'device_label' => UserAgentLabel::from($this->resource->user_agent),
            'last_activity_at' => Carbon::createFromTimestamp($this->resource->last_activity)->toIso8601String(),
        ];
    }
}
