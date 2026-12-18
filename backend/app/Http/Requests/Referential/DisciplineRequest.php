<?php

namespace App\Http\Requests\Referential;

use App\Models\Discipline;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class DisciplineRequest extends FormRequest
{
    public function authorize(): bool
    {
        $discipline = $this->route('discipline');

        return $discipline instanceof Discipline
            ? ($this->user()?->can('update', $discipline) ?? false)
            : ($this->user()?->can('create', Discipline::class) ?? false);
    }

    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        $required = $this->isMethod('POST') ? 'required' : 'sometimes';

        return [
            'name' => [$required, 'string', 'max:120', Rule::unique('disciplines', 'name')->ignore($this->route('discipline')?->id)],
            'description' => ['sometimes', 'nullable', 'string', 'max:5000'],
        ];
    }

    protected function prepareForValidation(): void
    {
        foreach (['name', 'description'] as $key) {
            if (is_string($this->input($key))) {
                $this->merge([$key => trim($this->input($key)) === '' && $key === 'description' ? null : trim($this->input($key))]);
            }
        }
    }
}
