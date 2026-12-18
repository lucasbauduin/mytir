<?php

namespace App\Http\Requests\Season;

use App\Models\AgeCategory;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class AgeCategoryRequest extends FormRequest
{
    public function authorize(): bool
    {
        $category = $this->route('age_category');

        return $category instanceof AgeCategory
            ? ($this->user()?->can('update', $category) ?? false)
            : ($this->user()?->can('create', AgeCategory::class) ?? false);
    }

    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:100', Rule::unique('age_categories', 'name')->ignore($this->route('age_category')?->id)],
        ];
    }
}
