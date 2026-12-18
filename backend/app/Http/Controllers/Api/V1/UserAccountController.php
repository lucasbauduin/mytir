<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\Account\DeactivateUser;
use App\Actions\Account\ReactivateUser;
use App\Actions\Account\UpdateUserAccount;
use App\Http\Controllers\Controller;
use App\Http\Requests\Account\ListUsersRequest;
use App\Http\Requests\Account\UpdateUserAccountRequest;
use App\Http\Resources\UserResource;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class UserAccountController extends Controller
{
    public function index(ListUsersRequest $request): AnonymousResourceCollection
    {
        $query = User::query()->orderBy('last_name')->orderBy('first_name')->orderBy('id');

        if ($request->filled('role')) {
            $query->where('role', $request->input('role'));
        }
        if ($request->filled('status')) {
            $query->where('status', $request->input('status'));
        }
        if ($request->filled('q')) {
            $like = '%'.addcslashes(trim((string) $request->input('q')), '\\%_').'%';
            $query->where(fn ($q) => $q->where('last_name', 'like', $like)->orWhere('first_name', 'like', $like)
                ->orWhere('email', 'like', $like)->orWhere('license_number', 'like', $like));
        }

        return UserResource::collection($query->paginate((int) $request->input('per_page', 25))->withQueryString());
    }

    public function show(Request $request, User $user): UserResource
    {
        $request->user()->can('view', $user) || abort(403);

        return new UserResource($user);
    }

    public function update(UpdateUserAccountRequest $request, User $user, UpdateUserAccount $update): UserResource
    {
        return new UserResource($update($request->user(), $user, $request->validated()));
    }

    public function deactivate(Request $request, User $user, DeactivateUser $deactivate): UserResource
    {
        $request->user()->can('deactivate', $user) || abort(403);

        return new UserResource($deactivate($request->user(), $user));
    }

    public function reactivate(Request $request, User $user, ReactivateUser $reactivate): UserResource
    {
        $request->user()->can('reactivate', $user) || abort(403);

        return new UserResource($reactivate($request->user(), $user));
    }
}
