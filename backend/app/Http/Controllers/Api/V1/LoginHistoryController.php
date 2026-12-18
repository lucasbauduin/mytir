<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\LoginLogResource;
use App\Models\LoginLog;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class LoginHistoryController extends Controller
{
    /** Connexions réussies et tentatives échouées visant le compte authentifié ; jamais celles d'un autre compte. */
    public function __invoke(Request $request): AnonymousResourceCollection
    {
        $request->validate(['per_page' => ['sometimes', 'integer', 'min:1', 'max:100']]);

        $logs = LoginLog::where('user_id', $request->user()->id)
            ->orderByDesc('created_at')->orderByDesc('id')
            ->paginate((int) $request->query('per_page', 25));

        return LoginLogResource::collection($logs);
    }
}
