<?php

namespace App\Http\Resources;

use App\Models\ClubSetting;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin ClubSetting */
class ClubSettingResource extends JsonResource
{
    public static $wrap = 'data';

    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'club_name' => $this->club_name,
            'address' => $this->address,
            'postal_code' => $this->postal_code,
            'city' => $this->city,
            'contact_email' => $this->contact_email,
            'phone' => $this->phone,
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
