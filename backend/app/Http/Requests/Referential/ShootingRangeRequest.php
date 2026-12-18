<?php

namespace App\Http\Requests\Referential;

use App\Models\ShootingRange;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ShootingRangeRequest extends FormRequest
{
    public function authorize(): bool
    {
        $range = $this->route('shooting_range');

        return $range instanceof ShootingRange
            ? ($this->user()?->can('update', $range) ?? false)
            : ($this->user()?->can('create', ShootingRange::class) ?? false);
    }

    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        $required = $this->isMethod('POST') ? 'required' : 'sometimes';
        $current = $this->route('shooting_range');

        return [
            'name' => [$required, 'string', 'max:150', Rule::unique('shooting_ranges', 'name')
                ->where(fn ($query) => $query
                    ->where('postal_code', $this->input('postal_code', $current?->postal_code))
                    ->where('city', $this->input('city', $current?->city)))
                ->ignore($current?->id)],
            'address' => [$required, 'string', 'max:255'],
            'postal_code' => [$required, 'string', 'max:20'],
            'city' => [$required, 'string', 'max:120'],
            'additional_info' => ['sometimes', 'nullable', 'string', 'max:5000'],
        ];
    }

    protected function prepareForValidation(): void
    {
        $clean = [];
        foreach (['name', 'address', 'postal_code', 'city', 'additional_info'] as $key) {
            if (is_string($this->input($key))) {
                $value = trim($this->input($key));
                $clean[$key] = $key === 'additional_info' && $value === '' ? null : $value;
            }
        }
        $current = $this->route('shooting_range');
        // L'identité (nom, code postal, ville) doit rester unique même si le nom n'est pas renvoyé.
        if ($current instanceof ShootingRange && ! array_key_exists('name', $clean)) {
            $clean['name'] = $current->name;
        }
        $this->merge($clean);
    }
}
