<?php

namespace App\Http\Requests\Season;

use App\Enums\Sex;
use App\Models\SeasonAgeCategory;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CategoryRuleRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('manageRules', $this->route('season')) ?? false;
    }

    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        $required = $this->route('rule') instanceof SeasonAgeCategory ? 'sometimes' : 'required';

        return [
            'age_category_id' => [$required, 'uuid', Rule::exists('age_categories', 'uuid')],
            'code' => [$required, 'string', 'max:20'],
            'sex' => [$required, Rule::enum(Sex::class)],
            'min_birth_date' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'max_birth_date' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
        ];
    }
}
