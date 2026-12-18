<?php

namespace App\Actions\ShootingRange;

use App\Models\ShootingRange;
use App\Models\User;
use App\Services\Audit\AuditTrail;
use Illuminate\Support\Facades\DB;

class CreateShootingRange
{
    public function __construct(private readonly AuditTrail $audit) {}

    /** @param array<string, mixed> $data */
    public function __invoke(User $actor, array $data): ShootingRange
    {
        return DB::transaction(function () use ($actor, $data) {
            $range = ShootingRange::create($data);
            $range->refresh();

            $this->audit->record(
                $actor,
                'SHOOTING_RANGE_CREATED',
                'shooting_range',
                $range->uuid,
                'Création d\'un stand.',
                null,
                $range->only([...ShootingRange::EDITABLE, 'is_active']),
            );

            return $range;
        });
    }
}
