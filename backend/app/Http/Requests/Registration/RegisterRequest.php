<?php

namespace App\Http\Requests\Registration;

use Illuminate\Foundation\Http\FormRequest;

class RegisterRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'user_id' => [$this->user()?->isSportsManagement() ? 'required' : 'sometimes', 'string', 'uuid', 'exists:users,uuid'],
        ];
    }
}
