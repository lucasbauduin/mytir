<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\Account\RequestPasswordReset;
use App\Actions\Account\ResetPassword;
use App\Http\Controllers\Controller;
use App\Http\Requests\Account\ForgotPasswordRequest;
use App\Http\Requests\Account\ResetPasswordRequest;
use Illuminate\Http\JsonResponse;

class PasswordResetController extends Controller
{
    public const FORGOT_MESSAGE = 'Si un compte actif correspond à cette adresse, un e-mail de réinitialisation vient d\'être envoyé.';

    public function forgot(ForgotPasswordRequest $request, RequestPasswordReset $requestReset): JsonResponse
    {
        $requestReset($request->validated('email'));

        return response()->json(['message' => self::FORGOT_MESSAGE], 202);
    }

    public function reset(ResetPasswordRequest $request, ResetPassword $reset): JsonResponse
    {
        $reset($request->validated('email'), $request->validated('token'), $request->validated('password'));

        return response()->json(['message' => 'Votre mot de passe a été modifié. Vous pouvez vous connecter.']);
    }
}
