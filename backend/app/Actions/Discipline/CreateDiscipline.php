<?php

namespace App\Actions\Discipline;

use App\Models\Discipline;
use App\Models\User;
use App\Services\Audit\AuditTrail;
use Illuminate\Support\Facades\DB;

class CreateDiscipline
{
    public function __construct(private readonly AuditTrail $audit) {}

    /** @param array{name: string, description?: string|null} $data */
    public function __invoke(User $actor, array $data): Discipline
    {
        return DB::transaction(function () use ($actor, $data) {
            $discipline = Discipline::create(['name' => $data['name'], 'description' => $data['description'] ?? null]);
            $discipline->refresh();

            $this->audit->record($actor, 'DISCIPLINE_CREATED', 'discipline', $discipline->uuid, 'Création d\'une discipline.', null, [
                'name' => $discipline->name,
                'description' => $discipline->description,
                'is_active' => $discipline->is_active,
            ]);

            return $discipline;
        });
    }
}
