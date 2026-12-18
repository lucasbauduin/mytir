<?php

namespace App\Actions\Discipline;

use App\Models\Discipline;
use App\Models\User;
use App\Services\Audit\AuditTrail;
use Illuminate\Support\Facades\DB;

/** Activation / désactivation idempotente : l'historique est conservé, rien n'est supprimé. */
class SetDisciplineActive
{
    public function __construct(private readonly AuditTrail $audit) {}

    public function __invoke(User $actor, Discipline $target, bool $active): Discipline
    {
        return DB::transaction(function () use ($actor, $target, $active) {
            $discipline = Discipline::query()->whereKey($target->id)->lockForUpdate()->firstOrFail();

            if ($discipline->is_active !== $active) {
                $discipline->forceFill(['is_active' => $active])->save();
                $this->audit->record(
                    $actor,
                    $active ? 'DISCIPLINE_ACTIVATED' : 'DISCIPLINE_DEACTIVATED',
                    'discipline',
                    $discipline->uuid,
                    $active ? 'Activation d\'une discipline.' : 'Désactivation d\'une discipline.',
                    ['is_active' => ! $active],
                    ['is_active' => $active],
                );
            }

            return $discipline;
        });
    }
}
