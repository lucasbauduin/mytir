<?php

namespace App\Http\Requests\Registration;

use App\Http\Requests\Registration\Concerns\HasExceptionalCorrection;
use Illuminate\Foundation\Http\FormRequest;

class RegisterRequest extends FormRequest
{
    use HasExceptionalCorrection;

    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'user_id' => [$this->user()?->isSportsManagement() ? 'required' : 'sometimes', 'string', 'uuid', 'exists:users,uuid'],
            ...$this->correctionRules(),
        ];
    }
}
