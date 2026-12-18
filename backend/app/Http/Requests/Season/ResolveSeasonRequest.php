<?php

namespace App\Http\Requests\Season;

use App\Models\SportSeason;
use Illuminate\Foundation\Http\FormRequest;

class ResolveSeasonRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('viewAny', SportSeason::class) ?? false;
    }

    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'start_date' => ['required', 'date_format:Y-m-d'],
            'end_date' => ['required', 'date_format:Y-m-d'],
        ];
    }
}
