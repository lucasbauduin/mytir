<?php

namespace App\Http\Resources;

use App\Http\Resources\AgeCategoryResultResource as CategoryResource;
use App\Models\User;
use App\Services\Season\AgeCategoryCalculator;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin User */
class UserResource extends JsonResource
{
    public static $wrap = 'data';

    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->uuid,
            'last_name' => $this->last_name,
            'first_name' => $this->first_name,
            'email' => $this->email,
            'phone' => $this->phone,
            'license_number' => $this->license_number,
            'birth_date' => $this->birth_date?->toDateString(),
            'sex' => $this->sex?->value,
            'role' => $this->role->value,
            'status' => $this->status->value,
            'category' => $this->when(
                $request->routeIs('me', 'me.update', 'users.show', 'users.update'),
                fn () => new CategoryResource(app(AgeCategoryCalculator::class)->forUser($this->resource)),
            ),
            'pending_email' => $this->when($request->routeIs('me', 'me.update'), fn () => $this->pendingEmailChange()?->new_email),
        ];
    }
}
