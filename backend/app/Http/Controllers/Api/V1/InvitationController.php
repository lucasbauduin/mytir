<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\Account\InviteUser;
use App\Http\Controllers\Controller;
use App\Http\Requests\Account\InviteUserRequest;
use App\Http\Resources\UserResource;
use Illuminate\Http\JsonResponse;

class InvitationController extends Controller
{
    public function store(InviteUserRequest $request, InviteUser $invite): JsonResponse
    {
        $user = $invite($request->user(), $request->validated());

        return (new UserResource($user))->response()->setStatusCode(201);
    }
}
