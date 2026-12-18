<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\Profile\RevokeSessions;
use App\Http\Controllers\Controller;
use App\Http\Resources\SessionResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;

class MeSessionController extends Controller
{
    /** Uniquement les sessions du compte authentifié. */
    public function index(Request $request): AnonymousResourceCollection
    {
        $sessions = DB::table('sessions')
            ->where('user_id', $request->user()->id)
            ->orderByDesc('last_activity')
            ->get(['id', 'ip_address', 'user_agent', 'last_activity']);

        return SessionResource::collection($sessions);
    }

    public function destroy(Request $request, string $session, RevokeSessions $revoke): Response|JsonResponse
    {
        if (! $revoke->one($request->user(), $session, $request->session()->getId())) {
            return response()->json(['message' => 'Session introuvable.'], 404);
        }

        return response()->noContent();
    }

    public function destroyOthers(Request $request, RevokeSessions $revoke): JsonResponse
    {
        return response()->json(['revoked' => $revoke->others($request->user(), $request->session()->getId())]);
    }
}
