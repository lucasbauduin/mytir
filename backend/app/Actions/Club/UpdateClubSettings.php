<?php

namespace App\Actions\Club;

use App\Models\ClubSetting;
use App\Models\User;
use App\Services\Audit\AuditTrail;
use App\Services\Club\ClubSettings;
use Illuminate\Support\Facades\DB;

class UpdateClubSettings
{
    public function __construct(private readonly AuditTrail $audit, private readonly ClubSettings $settings) {}

    /** @param array<string, mixed> $data */
    public function __invoke(User $actor, array $data): ClubSetting
    {
        $settings = DB::transaction(function () use ($actor, $data) {
            ClubSetting::instance();
            $row = ClubSetting::query()->whereKey(ClubSetting::SINGLETON_ID)->lockForUpdate()->firstOrFail();
            $row->fill($data);

            if ($row->isDirty()) {
                $new = $row->getDirty();
                $old = array_intersect_key($row->getOriginal(), $new);
                $row->save();
                $this->audit->record($actor, 'CLUB_SETTINGS_UPDATED', 'club_settings', (string) $row->id, 'Modification des paramètres du club.', $old, $new);
            }

            return $row;
        });

        $this->settings->forget();

        return $settings;
    }
}
