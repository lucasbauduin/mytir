<?php

namespace App\Http\Requests\Mail;

use App\Enums\EmailStatus;
use App\Enums\EmailType;
use App\Models\EmailLog;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ListEmailLogsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('viewAny', EmailLog::class) ?? false;
    }

    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'status' => ['sometimes', Rule::enum(EmailStatus::class)],
            'type' => ['sometimes', Rule::enum(EmailType::class)],
            'recipient' => ['sometimes', 'nullable', 'string', 'max:254'],
            'from' => ['sometimes', 'date'],
            'to' => ['sometimes', 'date'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ];
    }
}
