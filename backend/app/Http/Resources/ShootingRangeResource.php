<?php

namespace App\Http\Resources;

use App\Models\ShootingRange;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin ShootingRange */
class ShootingRangeResource extends JsonResource
{
    public static $wrap = 'data';

    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->uuid,
            'name' => $this->name,
            'address' => $this->address,
            'postal_code' => $this->postal_code,
            'city' => $this->city,
            'additional_info' => $this->additional_info,
            'is_active' => $this->is_active,
        ];
    }
}
