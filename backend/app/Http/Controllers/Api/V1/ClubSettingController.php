<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\Club\UpdateClubSettings;
use App\Http\Controllers\Controller;
use App\Http\Requests\Club\UpdateClubSettingsRequest;
use App\Http\Resources\ClubSettingResource;
use App\Models\ClubSetting;
use Illuminate\Support\Facades\Gate;

class ClubSettingController extends Controller
{
    public function show(): ClubSettingResource
    {
        $settings = ClubSetting::instance();
        Gate::authorize('view', $settings);

        return new ClubSettingResource($settings);
    }

    public function update(UpdateClubSettingsRequest $request, UpdateClubSettings $update): ClubSettingResource
    {
        return new ClubSettingResource($update($request->user(), $request->validated()));
    }
}
