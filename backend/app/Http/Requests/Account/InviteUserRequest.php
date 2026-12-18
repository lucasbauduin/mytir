<?php

namespace App\Http\Requests\Account;

use App\Enums\Role;
use App\Enums\Sex;
use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class InviteUserRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('invite', User::class) ?? false;
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('email'))) {
            $this->merge(['email' => mb_strtolower(trim($this->input('email')))]);
        }
    }

    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        // Licence, date de naissance et sexe : obligatoires pour un COMPETITOR, facultatifs pour la gestion sportive.
        $competitor = fn () => $this->input('role') === Role::Competitor->value;

        return [
            'last_name' => ['required', 'string', 'max:120'],
            'first_name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'string', 'email', 'max:254'],
            'role' => ['required', Rule::enum(Role::class)],
            'phone' => ['nullable', 'string', 'max:40'],
            'license_number' => [Rule::requiredIf($competitor), 'nullable', 'string', 'max:60'],
            'birth_date' => [Rule::requiredIf($competitor), 'nullable', 'date_format:Y-m-d', 'before_or_equal:today'],
            'sex' => [Rule::requiredIf($competitor), 'nullable', Rule::enum(Sex::class)],
        ];
    }
}
