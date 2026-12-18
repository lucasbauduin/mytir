<?php

namespace App\Http\Requests\Registration;

use App\Models\Registration;
use App\Services\Registration\RegistrationExporter;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ExportRegistrationsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('viewAny', Registration::class) ?? false;
    }

    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'format' => ['required', Rule::in(RegistrationExporter::FORMATS)],
            'competition_id' => ['sometimes', 'uuid'],
            'discipline_id' => ['sometimes', 'uuid'],
            'series_id' => ['sometimes', 'uuid'],
            'last_name' => ['sometimes', 'nullable', 'string', 'max:100'],
            'first_name' => ['sometimes', 'nullable', 'string', 'max:100'],
            'include_cancelled' => ['sometimes', Rule::in(['true', 'false', '1', '0', true, false, 1, 0])],
        ];
    }

    /** @return array<string, string> filtres effectivement appliqués (non vides) */
    public function filters(): array
    {
        return array_filter(
            $this->only(['competition_id', 'discipline_id', 'series_id', 'last_name', 'first_name']),
            fn ($v) => is_string($v) && trim($v) !== '',
        );
    }
}
