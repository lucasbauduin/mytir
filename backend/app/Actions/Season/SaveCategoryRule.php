<?php

namespace App\Actions\Season;

use App\Exceptions\DomainRuleException;
use App\Models\AgeCategory;
use App\Models\SeasonAgeCategory;
use App\Models\SportSeason;
use App\Models\User;
use App\Services\Audit\AuditTrail;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Création, modification et suppression des règles de catégorie d'une saison non commencée. */
class SaveCategoryRule
{
    public function __construct(private readonly AuditTrail $audit) {}

    /** @param array<string, mixed> $data */
    public function create(User $actor, SportSeason $season, array $data): SeasonAgeCategory
    {
        return DB::transaction(function () use ($actor, $season, $data) {
            $locked = $this->lockSeason($season);
            $rule = new SeasonAgeCategory(['sport_season_id' => $locked->id]);
            $this->fillAndValidate($rule, $data);
            $rule->save();
            $this->audit->record($actor, 'SEASON_CATEGORY_RULE_CREATED', 'season_age_category', $rule->uuid, 'Création d\'une règle de catégorie.', null, $this->snapshot($rule));

            return $rule;
        });
    }

    /** @param array<string, mixed> $data */
    public function update(User $actor, SportSeason $season, SeasonAgeCategory $target, array $data): SeasonAgeCategory
    {
        return DB::transaction(function () use ($actor, $season, $target, $data) {
            $this->lockSeason($season);
            $rule = SeasonAgeCategory::query()->whereKey($target->id)->lockForUpdate()->firstOrFail();
            $before = $this->snapshot($rule);
            $this->fillAndValidate($rule, $data);

            if ($rule->isDirty()) {
                $rule->save();
                $after = $this->snapshot($rule);
                $changed = array_flip(array_keys(array_diff_assoc($after, $before)));
                $this->audit->record($actor, 'SEASON_CATEGORY_RULE_UPDATED', 'season_age_category', $rule->uuid, 'Modification d\'une règle de catégorie.', array_intersect_key($before, $changed), array_intersect_key($after, $changed));
            }

            return $rule;
        });
    }

    public function delete(User $actor, SportSeason $season, SeasonAgeCategory $target): void
    {
        DB::transaction(function () use ($actor, $season, $target) {
            $this->lockSeason($season);
            $rule = SeasonAgeCategory::query()->whereKey($target->id)->lockForUpdate()->firstOrFail();
            $before = $this->snapshot($rule);
            $rule->delete();
            $this->audit->record($actor, 'SEASON_CATEGORY_RULE_DELETED', 'season_age_category', $rule->uuid, 'Suppression d\'une règle de catégorie.', $before, null);
        });
    }

    private function lockSeason(SportSeason $season): SportSeason
    {
        $locked = SportSeason::query()->whereKey($season->id)->lockForUpdate()->firstOrFail();

        if ($locked->hasStarted()) {
            throw new DomainRuleException('Les règles de catégorie d\'une saison commencée ou passée ne peuvent plus être modifiées.', 'SEASON_RULES_LOCKED');
        }

        return $locked;
    }

    /** @param array<string, mixed> $data */
    private function fillAndValidate(SeasonAgeCategory $rule, array $data): void
    {
        if (isset($data['age_category_id'])) {
            $data['age_category_id'] = AgeCategory::query()->where('uuid', $data['age_category_id'])->value('id');
        }
        $rule->fill($data);

        if ($rule->min_birth_date && $rule->max_birth_date && $rule->min_birth_date->gt($rule->max_birth_date)) {
            throw ValidationException::withMessages(['max_birth_date' => 'La borne maximale doit être postérieure ou égale à la borne minimale.']);
        }

        $siblings = SeasonAgeCategory::query()
            ->where('sport_season_id', $rule->sport_season_id)
            ->where('sex', $rule->sex->value)
            ->when($rule->exists, fn ($q) => $q->where('id', '!=', $rule->id));

        if ((clone $siblings)->where('code', $rule->code)->exists()) {
            throw ValidationException::withMessages(['code' => 'Ce code existe déjà pour cette saison et ce sexe.']);
        }

        $overlap = $siblings
            ->when($rule->max_birth_date, fn ($q, $max) => $q->where(fn ($w) => $w->whereNull('min_birth_date')->orWhere('min_birth_date', '<=', $max->toDateString())))
            ->when($rule->min_birth_date, fn ($q, $min) => $q->where(fn ($w) => $w->whereNull('max_birth_date')->orWhere('max_birth_date', '>=', $min->toDateString())))
            ->exists();

        if ($overlap) {
            throw ValidationException::withMessages(['min_birth_date' => 'Cette plage de naissance chevauche une autre règle pour le même sexe.']);
        }
    }

    /** @return array<string, mixed> */
    private function snapshot(SeasonAgeCategory $rule): array
    {
        return [
            'code' => $rule->code,
            'sex' => $rule->sex->value,
            'age_category' => AgeCategory::query()->whereKey($rule->age_category_id)->value('uuid'),
            'min_birth_date' => $rule->min_birth_date?->toDateString(),
            'max_birth_date' => $rule->max_birth_date?->toDateString(),
        ];
    }
}
