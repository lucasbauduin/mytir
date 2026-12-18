<?php

namespace App\Actions\ShootingRange;

use App\Models\ShootingRange;
use App\Models\User;
use App\Services\Audit\AuditTrail;
use Illuminate\Support\Facades\DB;

/** Activation / désactivation idempotente : l'historique est conservé, rien n'est supprimé. */
class SetShootingRangeActive
{
    public function __construct(private readonly AuditTrail $audit) {}

    public function __invoke(User $actor, ShootingRange $target, bool $active): ShootingRange
    {
        return DB::transaction(function () use ($actor, $target, $active) {
            $range = ShootingRange::query()->whereKey($target->id)->lockForUpdate()->firstOrFail();

            if ($range->is_active !== $active) {
                $range->forceFill(['is_active' => $active])->save();
                $this->audit->record(
                    $actor,
                    $active ? 'SHOOTING_RANGE_ACTIVATED' : 'SHOOTING_RANGE_DEACTIVATED',
                    'shooting_range',
                    $range->uuid,
                    $active ? 'Activation d\'un stand.' : 'Désactivation d\'un stand.',
                    ['is_active' => ! $active],
                    ['is_active' => $active],
                );
            }

            return $range;
        });
    }
}
