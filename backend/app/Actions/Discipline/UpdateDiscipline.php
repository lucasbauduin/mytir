<?php

namespace App\Actions\Discipline;

use App\Models\Discipline;
use App\Models\User;
use App\Services\Audit\AuditTrail;
use Illuminate\Support\Facades\DB;

class UpdateDiscipline
{
    public function __construct(private readonly AuditTrail $audit) {}

    /** @param array<string, mixed> $data */
    public function __invoke(User $actor, Discipline $target, array $data): Discipline
    {
        return DB::transaction(function () use ($actor, $target, $data) {
            $discipline = Discipline::query()->whereKey($target->id)->lockForUpdate()->firstOrFail();
            $discipline->fill($data);

            if ($discipline->isDirty()) {
                $changed = array_keys($discipline->getDirty());
                $old = array_intersect_key($discipline->getOriginal(), array_flip($changed));
                $new = $discipline->getDirty();
                $discipline->save();
                $this->audit->record($actor, 'DISCIPLINE_UPDATED', 'discipline', $discipline->uuid, 'Modification d\'une discipline.', $old, $new);
            }

            return $discipline;
        });
    }
}
