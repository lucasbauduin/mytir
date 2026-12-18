<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\Registration\RegisterToSeries;
use App\Http\Controllers\Controller;
use App\Http\Requests\Registration\ListRegistrationsRequest;
use App\Http\Requests\Registration\RegisterRequest;
use App\Http\Resources\RegistrationResource;
use App\Models\Registration;
use App\Models\Series;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;

class RegistrationController extends Controller
{
    private const RELATIONS = ['series.competitionDiscipline.competition', 'series.competitionDiscipline.discipline', 'user', 'creator'];

    /** Registrations de la gestion sportive, filtrables. */
    public function index(ListRegistrationsRequest $request): AnonymousResourceCollection
    {
        $query = Registration::query()->with(self::RELATIONS)->orderByDesc('id');

        $query->when($request->filled('status'), fn (Builder $q) => $q->where('status', $request->input('status')));
        $query->when($request->filled('series_id'), fn (Builder $q) => $q->whereHas('series', fn ($s) => $s->where('uuid', $request->input('series_id'))));
        $query->when($request->filled('competition_id'), fn (Builder $q) => $q->whereHas('series.competitionDiscipline.competition', fn ($c) => $c->where('uuid', $request->input('competition_id'))));
        $query->when($request->filled('discipline_id'), fn (Builder $q) => $q->whereHas('series.competitionDiscipline.discipline', fn ($d) => $d->where('uuid', $request->input('discipline_id'))));
        $query->when($request->filled('last_name'), fn (Builder $q) => $q->whereHas('user', fn ($u) => $u->where('last_name', 'like', $this->like($request->input('last_name')))));
        $query->when($request->filled('first_name'), fn (Builder $q) => $q->whereHas('user', fn ($u) => $u->where('first_name', 'like', $this->like($request->input('first_name')))));

        return RegistrationResource::collection($query->paginate((int) $request->input('per_page', 25))->withQueryString());
    }

    /** Les inscriptions du compétiteur authentifié, triées par date de série. */
    public function mine(ListRegistrationsRequest $request): AnonymousResourceCollection
    {
        $query = Registration::query()->with(self::RELATIONS)
            ->where('registrations.user_id', $request->user()->id)
            ->join('series', 'series.id', '=', 'registrations.series_id')
            ->select('registrations.*')
            ->orderBy('series.date')->orderBy('series.start_time')->orderBy('registrations.id')
            ->when($request->filled('status'), fn (Builder $q) => $q->where('registrations.status', $request->input('status')));

        return RegistrationResource::collection($query->paginate((int) $request->input('per_page', 25))->withQueryString());
    }

    public function store(RegisterRequest $request, Series $series, RegisterToSeries $register): JsonResponse
    {
        $actor = $request->user();
        $series->load('competitionDiscipline.competition');
        abort_unless(Gate::allows('view', $series), 404);

        $competitor = $request->filled('user_id') ? User::query()->where('uuid', $request->input('user_id'))->firstOrFail() : $actor;
        Gate::authorize('create', [Registration::class, $competitor]);

        $registration = $register($actor, $series, $competitor)->load(self::RELATIONS);

        return (new RegistrationResource($registration))->response()->setStatusCode(201);
    }

    private function like(string $value): string
    {
        return '%'.addcslashes(trim($value), '\\%_').'%';
    }
}
