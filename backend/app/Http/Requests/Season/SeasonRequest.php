<?php

namespace App\Http\Requests\Season;

use App\Models\SportSeason;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SeasonRequest extends FormRequest
{
    public function authorize(): bool
    {
        $season = $this->route('season');

        return $season instanceof SportSeason
            ? ($this->user()?->can('update', $season) ?? false)
            : ($this->user()?->can('create', SportSeason::class) ?? false);
    }

    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        $season = $this->route('season');
        $required = $season instanceof SportSeason ? 'sometimes' : 'required';

        return [
            'name' => [$required, 'string', 'max:80', Rule::unique('sport_seasons', 'name')->ignore($season?->id)],
            'start_date' => [$required, 'date_format:Y-m-d'],
            'end_date' => array_filter([$required, 'date_format:Y-m-d', $this->has('start_date') ? 'after_or_equal:start_date' : null]),
            'is_active' => ['sometimes', 'boolean'],
        ];
    }
}
