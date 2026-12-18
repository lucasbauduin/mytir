<?php

namespace App\Http\Requests\Registration;

use Illuminate\Foundation\Http\FormRequest;

class RecordResultRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Pas de score maximal métier en V1 ; la borne supérieure est celle de la colonne DECIMAL(8,2).
     *
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return ['score' => ['required', 'numeric', 'min:0', 'max:999999.99', 'decimal:0,2']];
    }
}
