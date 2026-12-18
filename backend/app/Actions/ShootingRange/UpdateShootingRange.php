<?php

namespace App\Actions\ShootingRange;

use App\Models\ShootingRange;
use App\Models\User;
use App\Services\Audit\AuditTrail;
use Illuminate\Support\Facades\DB;

class UpdateShootingRange
{
    public function __construct(private readonly AuditTrail $audit) {}

    /** @param array<string, mixed> $data */
    public function __invoke(User $actor, ShootingRange $target, array $data): ShootingRange
    {
        return DB::transaction(function () use ($actor, $target, $data) {
            $range = ShootingRange::query()->whereKey($target->id)->lockForUpdate()->firstOrFail();
            $range->fill($data);

            if ($range->isDirty()) {
                $new = $range->getDirty();
                $old = array_intersect_key($range->getOriginal(), $new);
                $range->save();
                $this->audit->record($actor, 'SHOOTING_RANGE_UPDATED', 'shooting_range', $range->uuid, 'Modification d\'un stand.', $old, $new);
            }

            return $range;
        });
    }
}
