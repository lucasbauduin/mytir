<?php

namespace App\Http\Requests\Account;

use App\Enums\Role;
use App\Enums\Sex;
use App\Models\User;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateUserAccountRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('manage', $this->route('user')) ?? false;
    }

    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'last_name' => ['sometimes', 'required', 'string', 'max:120'],
            'first_name' => ['sometimes', 'required', 'string', 'max:120'],
            'phone' => ['sometimes', 'nullable', 'string', 'max:40'],
            'role' => ['sometimes', 'required', Rule::enum(Role::class)],
            'license_number' => ['sometimes', 'nullable', 'string', 'max:60'],
            'birth_date' => ['sometimes', 'nullable', 'date_format:Y-m-d', 'before_or_equal:today'],
            'sex' => ['sometimes', 'nullable', Rule::enum(Sex::class)],
        ];
    }

    /** Licence, date de naissance et sexe restent obligatoires pour un compétiteur (état résultant). */
    public function after(): array
    {
        return [function (Validator $validator) {
            /** @var User $target */
            $target = $this->route('user');
            $data = $validator->getData();
            $role = $data['role'] ?? $target->role->value;

            if ($role !== Role::Competitor->value) {
                return;
            }

            $current = [
                'license_number' => $target->license_number,
                'birth_date' => $target->birth_date?->toDateString(),
                'sex' => $target->sex?->value,
            ];

            foreach ($current as $field => $value) {
                $resulting = array_key_exists($field, $data) ? $data[$field] : $value;
                if ($resulting === null || $resulting === '') {
                    $validator->errors()->add($field, 'Ce champ est obligatoire pour un compétiteur.');
                }
            }
        }];
    }
}
