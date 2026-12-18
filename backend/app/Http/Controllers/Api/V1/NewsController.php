<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\News\CreateNews;
use App\Actions\News\UpdateNews;
use App\Enums\NewsStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\News\ListNewsRequest;
use App\Http\Requests\News\NewsRequest;
use App\Http\Resources\NewsResource;
use App\Models\News;
use App\Services\News\NewsLifecycle;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

class NewsController extends Controller
{
    public function index(ListNewsRequest $request): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', News::class);
        $manager = $request->user()->isSportsManagement();

        $query = News::query()->with('creator')
            ->when(! $manager, fn ($q) => $q->where('status', NewsStatus::Published))
            ->when($manager && $request->filled('status'), fn ($q) => $q->where('status', $request->input('status')))
            ->when($request->filled('q'), fn ($q) => $q->where('title', 'like', '%'.addcslashes((string) $request->input('q'), '%_\\').'%'))
            ->orderByRaw('published_at IS NULL DESC')->orderByDesc('published_at')->orderByDesc('id');

        return NewsResource::collection($query->paginate((int) $request->input('per_page', 25))->withQueryString());
    }

    public function show(News $news): NewsResource
    {
        // Un brouillon ou une actualité archivée n'existe pas pour un compétiteur : 404 et non 403.
        abort_unless(Gate::allows('view', $news), 404);

        return new NewsResource($news->load('creator'));
    }

    public function store(NewsRequest $request, CreateNews $create): JsonResponse
    {
        $news = $create($request->user(), $request->validated())->load('creator');

        return (new NewsResource($news))->response()->setStatusCode(201);
    }

    public function update(NewsRequest $request, News $news, UpdateNews $update): NewsResource
    {
        return new NewsResource($update($request->user(), $news, $request->validated())->load('creator'));
    }

    public function publish(News $news, NewsLifecycle $lifecycle): NewsResource
    {
        Gate::authorize('manageLifecycle', $news);

        return new NewsResource($lifecycle->publish(request()->user(), $news)->load('creator'));
    }

    public function unpublish(News $news, NewsLifecycle $lifecycle): NewsResource
    {
        Gate::authorize('manageLifecycle', $news);

        return new NewsResource($lifecycle->unpublish(request()->user(), $news)->load('creator'));
    }

    public function archive(News $news, NewsLifecycle $lifecycle): NewsResource
    {
        Gate::authorize('manageLifecycle', $news);

        return new NewsResource($lifecycle->archive(request()->user(), $news)->load('creator'));
    }

    public function republish(News $news, NewsLifecycle $lifecycle): NewsResource
    {
        Gate::authorize('manageLifecycle', $news);

        return new NewsResource($lifecycle->republish(request()->user(), $news)->load('creator'));
    }

    public function destroy(News $news, NewsLifecycle $lifecycle): Response
    {
        Gate::authorize('manageLifecycle', $news);
        $lifecycle->delete(request()->user(), $news);

        return response()->noContent();
    }
}
