<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\Discipline\CreateDiscipline;
use App\Actions\Discipline\SetDisciplineActive;
use App\Actions\Discipline\UpdateDiscipline;
use App\Http\Controllers\Controller;
use App\Http\Requests\Referential\DisciplineRequest;
use App\Http\Resources\DisciplineResource;
use App\Models\Discipline;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;

class DisciplineController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', Discipline::class);
        $filters = $request->validate(['is_active' => ['sometimes', 'boolean']]);

        return DisciplineResource::collection(
            Discipline::query()
                ->when(array_key_exists('is_active', $filters), fn ($q) => $q->where('is_active', $request->boolean('is_active')))
                ->orderBy('name')->orderBy('id')->get()
        );
    }

    public function store(DisciplineRequest $request, CreateDiscipline $create): JsonResponse
    {
        return (new DisciplineResource($create($request->user(), $request->validated())))->response()->setStatusCode(201);
    }

    public function show(Discipline $discipline): DisciplineResource
    {
        Gate::authorize('view', $discipline);

        return new DisciplineResource($discipline);
    }

    public function update(DisciplineRequest $request, Discipline $discipline, UpdateDiscipline $update): DisciplineResource
    {
        return new DisciplineResource($update($request->user(), $discipline, $request->validated()));
    }

    public function activate(Request $request, Discipline $discipline, SetDisciplineActive $set): DisciplineResource
    {
        Gate::authorize('update', $discipline);

        return new DisciplineResource($set($request->user(), $discipline, true));
    }

    public function deactivate(Request $request, Discipline $discipline, SetDisciplineActive $set): DisciplineResource
    {
        Gate::authorize('update', $discipline);

        return new DisciplineResource($set($request->user(), $discipline, false));
    }
}
