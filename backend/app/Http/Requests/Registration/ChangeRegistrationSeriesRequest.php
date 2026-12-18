<?php

namespace App\Http\Requests\Registration;

use App\Http\Requests\Registration\Concerns\HasExceptionalCorrection;
use Illuminate\Foundation\Http\FormRequest;

class ChangeRegistrationSeriesRequest extends FormRequest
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
            'series_id' => ['required', 'string', 'uuid', 'exists:series,uuid'],
            ...$this->correctionRules(),
        ];
    }
}
