<?php

namespace App\Http\Resources;

use App\Models\SeasonAgeCategory;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin SeasonAgeCategory */
class SeasonAgeCategoryResource extends JsonResource
{
    public static $wrap = 'data';

    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->uuid,
            'code' => $this->code,
            'sex' => $this->sex->value,
            'min_birth_date' => $this->min_birth_date?->toDateString(),
            'max_birth_date' => $this->max_birth_date?->toDateString(),
            'age_category' => new AgeCategoryResource($this->category),
        ];
    }
}
