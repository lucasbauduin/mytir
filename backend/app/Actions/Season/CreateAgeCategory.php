<?php

namespace App\Actions\Season;

use App\Models\AgeCategory;
use App\Models\User;
use App\Services\Audit\AuditTrail;
use Illuminate\Support\Facades\DB;

class CreateAgeCategory
{
    public function __construct(private readonly AuditTrail $audit) {}

    public function __invoke(User $actor, string $name): AgeCategory
    {
        return DB::transaction(function () use ($actor, $name) {
            $category = AgeCategory::create(['name' => $name]);
            $this->audit->record($actor, 'AGE_CATEGORY_CREATED', 'age_category', $category->uuid, 'Création d\'une catégorie.', null, ['name' => $name]);

            return $category;
        });
    }
}
