<?php

namespace App\Http\Middleware;

use App\Actions\Auth\LogoutUser;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * À placer après l'authentification : refuse les comptes devenus inactifs et applique
 * la déconnexion après inactivité (30 min gestion sportive, 2 h compétiteur).
 */
class EnforceSessionPolicy
{
    public function __construct(private readonly LogoutUser $logout) {}

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user === null) {
            return $next($request);
        }

        $session = $request->session();
        $lastActivity = (int) $session->get('last_activity_at', 0);
        $timeout = $user->role->inactivityTimeoutMinutes() * 60;

        if (! $user->status->canAuthenticate()) {
            ($this->logout)($request);

            return response()->json(['message' => 'Non authentifié.'], 401);
        }

        if ($lastActivity > 0 && now()->timestamp - $lastActivity > $timeout) {
            ($this->logout)($request);

            return response()->json(['message' => 'Session expirée pour cause d\'inactivité.'], 401);
        }

        $session->put('last_activity_at', now()->timestamp);

        return $next($request);
    }
}
