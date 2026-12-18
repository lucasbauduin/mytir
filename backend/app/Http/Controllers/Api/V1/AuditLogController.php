<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Audit\ListAuditLogsRequest;
use App\Http\Resources\AuditLogResource;
use App\Models\AuditLog;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;

/** Consultation seule : le journal est en ajout seul, aucune route d'écriture n'existe. */
class AuditLogController extends Controller
{
    public const TIMEZONE = 'Europe/Paris';

    public function index(ListAuditLogsRequest $request): AnonymousResourceCollection
    {
        $actor = $request->input('actor');
        $query = AuditLog::query()->with('actor')->orderByDesc('created_at')->orderByDesc('id')
            ->when($actor === 'system', fn ($q) => $q->whereNull('actor_id'))
            ->when($actor !== null && $actor !== 'system', fn ($q) => $q->where('actor_id', User::where('uuid', $actor)->value('id') ?? 0))
            ->when($request->filled('action'), fn ($q) => $q->where('action', $request->input('action')))
            ->when($request->filled('entity_type'), fn ($q) => $q->where('entity_type', $request->input('entity_type')))
            ->when($request->filled('entity_id'), fn ($q) => $q->where('entity_id', $request->input('entity_id')))
            ->when($request->filled('from'), fn ($q) => $q->where('created_at', '>=', CarbonImmutable::parse($request->input('from'), self::TIMEZONE)->startOfDay()))
            ->when($request->filled('to'), fn ($q) => $q->where('created_at', '<=', CarbonImmutable::parse($request->input('to'), self::TIMEZONE)->endOfDay()));

        return AuditLogResource::collection($query->paginate((int) $request->input('per_page', 25))->withQueryString());
    }

    public function show(AuditLog $auditLog): AuditLogResource
    {
        Gate::authorize('view', $auditLog);

        return new AuditLogResource($auditLog->load('actor'));
    }

    /** Codes d'action déjà présents dans le journal, pour alimenter le filtre. */
    public function actions(): JsonResponse
    {
        Gate::authorize('viewAny', AuditLog::class);

        return response()->json(['data' => AuditLog::query()->distinct()->orderBy('action')->pluck('action')->all()]);
    }
}
