<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\NotificationResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/** Toutes les requêtes sont limitées aux notifications de l'utilisateur authentifié. */
class NotificationController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $request->validate([
            'unread' => ['sometimes', 'boolean'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ]);

        $query = $request->user()->notifications()->reorder()->orderByDesc('created_at')->orderByDesc('id')
            ->when($request->boolean('unread'), fn ($q) => $q->whereNull('read_at'));

        return NotificationResource::collection($query->paginate((int) $request->input('per_page', 25))->withQueryString());
    }

    public function unreadCount(Request $request): JsonResponse
    {
        return response()->json(['data' => ['count' => $request->user()->unreadNotifications()->count()]]);
    }

    public function read(Request $request, string $notification): NotificationResource
    {
        $found = $request->user()->notifications()->whereKey($notification)->firstOrFail();
        $found->markAsRead();

        return new NotificationResource($found->refresh());
    }
}
