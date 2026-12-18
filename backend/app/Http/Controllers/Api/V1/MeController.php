<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\Profile\UpdateProfile;
use App\Http\Controllers\Controller;
use App\Http\Requests\Profile\UpdateProfileRequest;
use App\Http\Resources\UserResource;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class MeController extends Controller
{
    public function __invoke(Request $request): UserResource
    {
        $user = $request->user();
        Gate::authorize('view', $user);

        return new UserResource($user);
    }

    public function update(UpdateProfileRequest $request, UpdateProfile $updateProfile): UserResource
    {
        Gate::authorize('update', $request->user());

        return new UserResource($updateProfile($request->user(), $request->profileData()));
    }
}
