<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Opération sensible : exige une saisie récente du mot de passe (connexion ou POST /auth/reauthenticate). */
class EnsureRecentAuthentication
{
    public function handle(Request $request, Closure $next): Response
    {
        $at = (int) $request->session()->get('reauthenticated_at', 0);
        $window = (int) config('account.reauth_window_minutes') * 60;

        if ($at === 0 || now()->timestamp - $at > $window) {
            return response()->json([
                'message' => 'Veuillez confirmer votre mot de passe pour effectuer cette opération.',
                'code' => 'REAUTH_REQUIRED',
            ], 403);
        }

        return $next($request);
    }
}
