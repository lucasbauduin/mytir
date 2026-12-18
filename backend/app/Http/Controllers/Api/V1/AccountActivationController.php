<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\Account\ActivateAccount;
use App\Http\Controllers\Controller;
use App\Http\Requests\Account\ActivateAccountRequest;
use App\Http\Resources\UserResource;
use Illuminate\Http\JsonResponse;

class AccountActivationController extends Controller
{
    /** Pas de connexion automatique : l'utilisateur se connecte ensuite normalement. */
    public function __invoke(ActivateAccountRequest $request, ActivateAccount $activate): JsonResponse
    {
        $user = $activate($request->validated('token'), $request->validated('password'));

        return (new UserResource($user))->response();
    }
}
