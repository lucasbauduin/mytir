<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\Competition\CreateCompetition;
use App\Actions\Competition\UpdateCompetition;
use App\Enums\CompetitionStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Competition\ChangeCompetitionStatusRequest;
use App\Http\Requests\Competition\CompetitionRequest;
use App\Http\Requests\Competition\ListCompetitionsRequest;
use App\Http\Resources\CompetitionResource;
use App\Models\Competition;
use App\Services\Competition\CompetitionLifecycle;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

class CompetitionController extends Controller
{
    private const RELATIONS = ['season', 'shootingRange', 'disciplines', 'creator'];

    public function index(ListCompetitionsRequest $request): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', Competition::class);
        $manager = $request->user()->isSportsManagement();
        $archived = $manager ? $request->input('archived', 'exclude') : 'exclude';

        $query = Competition::query()->with(self::RELATIONS)
            ->when(! $manager, fn ($q) => $q->visibleToCompetitors())
            ->when($archived === 'exclude', fn ($q) => $q->whereNull('archived_at'))
            ->when($archived === 'only', fn ($q) => $q->whereNotNull('archived_at'))
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->input('status')))
            ->when($request->filled('season'), fn ($q) => $q->whereHas('season', fn ($s) => $s->where('uuid', $request->input('season'))))
            ->when($request->filled('q'), fn ($q) => $q->where('name', 'like', '%'.addcslashes((string) $request->input('q'), '%_\\').'%'))
            ->orderByDesc('start_date')->orderByDesc('id');

        return CompetitionResource::collection($query->paginate((int) $request->input('per_page', 25))->withQueryString());
    }

    public function show(Competition $competition): CompetitionResource
    {
        // Un brouillon ou une archive n'existe pas pour un compétiteur : 404 et non 403.
        abort_unless(Gate::allows('view', $competition), 404);

        return new CompetitionResource($competition->load(self::RELATIONS));
    }

    public function store(CompetitionRequest $request, CreateCompetition $create): JsonResponse
    {
        $competition = $create($request->user(), $request->validated())->load(self::RELATIONS);

        return (new CompetitionResource($competition))->response()->setStatusCode(201);
    }

    public function update(CompetitionRequest $request, Competition $competition, UpdateCompetition $update): CompetitionResource
    {
        return new CompetitionResource($update($request->user(), $competition, $request->validated())->load(self::RELATIONS));
    }

    public function changeStatus(ChangeCompetitionStatusRequest $request, Competition $competition, CompetitionLifecycle $lifecycle): CompetitionResource
    {
        Gate::authorize('manageLifecycle', $competition);
        $updated = $lifecycle->transition($request->user(), $competition, CompetitionStatus::from($request->validated('status')));

        return new CompetitionResource($updated->load(self::RELATIONS));
    }

    public function archive(Competition $competition, CompetitionLifecycle $lifecycle): CompetitionResource
    {
        Gate::authorize('manageLifecycle', $competition);

        return new CompetitionResource($lifecycle->archive(request()->user(), $competition)->load(self::RELATIONS));
    }

    public function unarchive(Competition $competition, CompetitionLifecycle $lifecycle): CompetitionResource
    {
        Gate::authorize('manageLifecycle', $competition);

        return new CompetitionResource($lifecycle->unarchive(request()->user(), $competition)->load(self::RELATIONS));
    }

    public function destroy(Competition $competition, CompetitionLifecycle $lifecycle): Response
    {
        Gate::authorize('manageLifecycle', $competition);
        $lifecycle->delete(request()->user(), $competition);

        return response()->noContent();
    }
}
