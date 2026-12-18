<?php

namespace App\Http\Requests\Registration;

use App\Http\Requests\Registration\Concerns\HasExceptionalCorrection;
use Illuminate\Foundation\Http\FormRequest;

class CancelRegistrationRequest extends FormRequest
{
    use HasExceptionalCorrection;

    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        // Le commentaire interne est réservé à la gestion sportive (REGLES_METIER §7.3).
        return [
            'comment' => [$this->user()?->isSportsManagement() ? 'nullable' : 'prohibited', 'string', 'max:1000'],
            ...$this->correctionRules(),
        ];
    }
}
