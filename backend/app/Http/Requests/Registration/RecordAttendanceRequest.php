<?php

namespace App\Http\Requests\Registration;

use App\Enums\AttendanceStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class RecordAttendanceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return ['attendance_status' => ['required', 'string', Rule::enum(AttendanceStatus::class)]];
    }
}
