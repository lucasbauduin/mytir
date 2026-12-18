<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\Auth\AuthenticateUser;
use App\Actions\Auth\LogoutUser;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use App\Http\Resources\UserResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;

class AuthController extends Controller
{
    public function csrfCookie(): Response
    {
        return response()->noContent();
    }

    public function login(LoginRequest $request, AuthenticateUser $authenticate): JsonResponse
    {
        $user = $authenticate(
            $request->validated('email'),
            $request->validated('password'),
            (string) $request->ip(),
            $request->userAgent(),
        );

        Auth::guard('web')->login($user);
        $request->session()->regenerate();
        $request->session()->put('last_activity_at', now()->timestamp);
        $request->session()->put('reauthenticated_at', now()->timestamp);

        return (new UserResource($user))->response();
    }

    public function logout(Request $request, LogoutUser $logout): Response
    {
        $logout($request);

        return response()->noContent();
    }
}
