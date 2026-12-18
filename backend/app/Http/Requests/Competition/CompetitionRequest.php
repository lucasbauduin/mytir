<?php

namespace App\Http\Requests\Competition;

use App\Models\Competition;
use Illuminate\Foundation\Http\FormRequest;

class CompetitionRequest extends FormRequest
{
    public function authorize(): bool
    {
        $competition = $this->route('competition');

        return $competition instanceof Competition
            ? ($this->user()?->can('update', $competition) ?? false)
            : ($this->user()?->can('create', Competition::class) ?? false);
    }

    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        $required = $this->route('competition') instanceof Competition ? 'sometimes' : 'required';

        return [
            'name' => [$required, 'string', 'max:180'],
            'shooting_range_id' => [$required, 'uuid'],
            'start_date' => [$required, 'date_format:Y-m-d'],
            'end_date' => array_filter([$required, 'date_format:Y-m-d', $this->has('start_date') ? 'after_or_equal:start_date' : null]),
            'description' => ['sometimes', 'nullable', 'string', 'max:5000'],
            'discipline_ids' => ['sometimes', 'array', 'max:100'],
            'discipline_ids.*' => ['uuid', 'distinct'],
        ];
    }
}
