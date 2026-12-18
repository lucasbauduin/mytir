<?php

namespace App\Http\Requests\Club;

use App\Models\ClubSetting;
use Illuminate\Foundation\Http\FormRequest;

class UpdateClubSettingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('update', ClubSetting::instance()) ?? false;
    }

    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'club_name' => ['sometimes', 'required', 'string', 'max:150'],
            'address' => ['sometimes', 'nullable', 'string', 'max:255'],
            'postal_code' => ['sometimes', 'nullable', 'string', 'max:20'],
            'city' => ['sometimes', 'nullable', 'string', 'max:120'],
            'contact_email' => ['sometimes', 'nullable', 'email:rfc', 'max:255'],
            'phone' => ['sometimes', 'nullable', 'string', 'max:30'],
        ];
    }

    protected function prepareForValidation(): void
    {
        $clean = [];
        foreach (ClubSetting::EDITABLE as $key) {
            if (is_string($this->input($key))) {
                $value = trim($this->input($key));
                $clean[$key] = $key !== 'club_name' && $value === '' ? null : $value;
            }
        }
        $this->merge($clean);
    }
}
