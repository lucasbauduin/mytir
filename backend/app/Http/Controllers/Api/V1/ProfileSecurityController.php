<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\Profile\ChangePassword;
use App\Actions\Profile\ConfirmEmailChange;
use App\Actions\Profile\ReauthenticateUser;
use App\Actions\Profile\RequestEmailChange;
use App\Http\Controllers\Controller;
use App\Http\Requests\Profile\ChangePasswordRequest;
use App\Http\Requests\Profile\ConfirmEmailChangeRequest;
use App\Http\Requests\Profile\ReauthenticateRequest;
use App\Http\Requests\Profile\RequestEmailChangeRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

class ProfileSecurityController extends Controller
{
    public function reauthenticate(ReauthenticateRequest $request, ReauthenticateUser $reauthenticate): Response
    {
        $reauthenticate($request->user(), $request->validated('password'), $request);

        return response()->noContent();
    }

    public function changePassword(ChangePasswordRequest $request, ChangePassword $changePassword): JsonResponse
    {
        Gate::authorize('update', $request->user());

        $changePassword(
            $request->user(),
            $request->validated('current_password'),
            $request->validated('password'),
            $request->session()->getId(),
            (string) $request->ip(),
        );

        return response()->json(['message' => 'Votre mot de passe a été modifié. Les autres sessions ont été déconnectées.']);
    }

    public function requestEmailChange(RequestEmailChangeRequest $request, RequestEmailChange $requestChange): JsonResponse
    {
        Gate::authorize('update', $request->user());

        $requestChange($request->user(), $request->validated('email'));

        return response()->json([
            'message' => 'Si cette adresse peut être utilisée, un e-mail de validation vient d\'y être envoyé. Votre adresse actuelle reste active tant qu\'elle n\'est pas validée.',
        ], 202);
    }

    public function confirmEmailChange(ConfirmEmailChangeRequest $request, ConfirmEmailChange $confirm): JsonResponse
    {
        $confirm($request->validated('token'));

        return response()->json(['message' => 'Votre nouvelle adresse e-mail est validée. Utilisez-la pour vous connecter.']);
    }
}
