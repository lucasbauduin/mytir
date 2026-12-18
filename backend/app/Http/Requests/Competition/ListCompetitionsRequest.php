<?php

namespace App\Http\Requests\Competition;

use App\Enums\CompetitionStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ListCompetitionsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'status' => ['sometimes', Rule::enum(CompetitionStatus::class)],
            'season' => ['sometimes', 'uuid'],
            'q' => ['sometimes', 'string', 'max:100'],
            'archived' => ['sometimes', Rule::in(['exclude', 'include', 'only'])],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ];
    }
}
