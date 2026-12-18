<?php

namespace App\Http\Resources;

use App\Services\Season\AgeCategoryResult;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin AgeCategoryResult */
class AgeCategoryResultResource extends JsonResource
{
    public static $wrap = 'data';

    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'status' => $this->isComputed() ? 'computed' : 'not_computed',
            'reason' => $this->reason,
            'code' => $this->rule?->code,
            'name' => $this->rule?->category->name,
            'season' => $this->season ? ['id' => $this->season->uuid, 'name' => $this->season->name] : null,
        ];
    }
}
