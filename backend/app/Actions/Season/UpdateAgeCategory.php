<?php

namespace App\Actions\Season;

use App\Models\AgeCategory;
use App\Models\User;
use App\Services\Audit\AuditTrail;
use Illuminate\Support\Facades\DB;

class UpdateAgeCategory
{
    public function __construct(private readonly AuditTrail $audit) {}

    public function __invoke(User $actor, AgeCategory $target, string $name): AgeCategory
    {
        return DB::transaction(function () use ($actor, $target, $name) {
            $category = AgeCategory::query()->whereKey($target->id)->lockForUpdate()->firstOrFail();
            $old = $category->name;

            if ($old !== $name) {
                $category->update(['name' => $name]);
                $this->audit->record($actor, 'AGE_CATEGORY_UPDATED', 'age_category', $category->uuid, 'Modification d\'une catégorie.', ['name' => $old], ['name' => $name]);
            }

            return $category;
        });
    }
}
