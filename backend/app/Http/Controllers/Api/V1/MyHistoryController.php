<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Audit\ListMyHistoryRequest;
use App\Http\Resources\MyHistoryResource;
use App\Models\AuditLog;
use App\Models\Series;
use App\Services\Audit\PersonalHistory;
use Carbon\CarbonImmutable;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/** Vue personnelle : uniquement les événements dont l'utilisateur authentifié est le sujet. */
class MyHistoryController extends Controller
{
    public function __invoke(ListMyHistoryRequest $request): AnonymousResourceCollection
    {
        $page = AuditLog::query()
            ->where('subject_user_id', $request->user()->id)
            ->whereIn('action', PersonalHistory::actions())
            ->when($request->filled('from'), fn ($q) => $q->where('created_at', '>=', CarbonImmutable::parse($request->input('from'), AuditLogController::TIMEZONE)->startOfDay()))
            ->when($request->filled('to'), fn ($q) => $q->where('created_at', '<=', CarbonImmutable::parse($request->input('to'), AuditLogController::TIMEZONE)->endOfDay()))
            ->orderByDesc('created_at')->orderByDesc('id')
            ->paginate((int) $request->input('per_page', 25))
            ->withQueryString();

        $uuids = $page->getCollection()->map(fn (AuditLog $log) => $log->new_values['series_id'] ?? null)->filter()->unique()->all();
        $series = Series::query()->whereIn('uuid', $uuids)->with('competitionDiscipline.competition', 'competitionDiscipline.discipline')->get()->keyBy('uuid');
        $page->getCollection()->each(fn (AuditLog $log) => $log->setRelation('historySeries', $series->get($log->new_values['series_id'] ?? '')));

        return MyHistoryResource::collection($page);
    }
}
