<?php

namespace App\Http\Requests\Registration;

use App\Enums\RegistrationStatus;
use App\Models\Registration;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ListRegistrationsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->routeIs('me.registrations', 'me.registrations.history') || ($this->user()?->can('viewAny', Registration::class) ?? false);
    }

    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'competition_id' => ['sometimes', 'uuid'],
            'discipline_id' => ['sometimes', 'uuid'],
            'series_id' => ['sometimes', 'uuid'],
            'last_name' => ['sometimes', 'nullable', 'string', 'max:100'],
            'first_name' => ['sometimes', 'nullable', 'string', 'max:100'],
            'status' => ['sometimes', Rule::enum(RegistrationStatus::class)],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ];
    }
}
