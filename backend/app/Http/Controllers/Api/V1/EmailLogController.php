<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\Mail\RetryEmail;
use App\Http\Controllers\Controller;
use App\Http\Requests\Mail\ListEmailLogsRequest;
use App\Http\Resources\EmailLogResource;
use App\Models\EmailLog;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;

class EmailLogController extends Controller
{
    public function index(ListEmailLogsRequest $request): AnonymousResourceCollection
    {
        $query = EmailLog::query()->orderByDesc('created_at')->orderByDesc('id')
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->input('status')))
            ->when($request->filled('type'), fn ($q) => $q->where('type', $request->input('type')))
            ->when($request->filled('recipient'), fn ($q) => $q->where('recipient', 'like', '%'.addcslashes((string) $request->input('recipient'), '%_\\').'%'))
            ->when($request->filled('from'), fn ($q) => $q->where('created_at', '>=', $request->date('from')->startOfDay()))
            ->when($request->filled('to'), fn ($q) => $q->where('created_at', '<=', $request->date('to')->endOfDay()));

        return EmailLogResource::collection($query->paginate((int) $request->input('per_page', 25))->withQueryString());
    }

    public function show(EmailLog $emailLog): EmailLogResource
    {
        Gate::authorize('view', $emailLog);

        return new EmailLogResource($emailLog->load('attempts'));
    }

    public function retry(Request $request, EmailLog $emailLog, RetryEmail $retry): EmailLogResource
    {
        Gate::authorize('retry', $emailLog);

        return new EmailLogResource($retry($request->user(), $emailLog)->load('attempts'));
    }
}
