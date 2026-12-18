<?php

namespace App\Http\Requests\Series;

use App\Models\Competition;
use App\Models\Series;
use Illuminate\Foundation\Http\FormRequest;

class SeriesRequest extends FormRequest
{
    public function authorize(): bool
    {
        $series = $this->route('series');

        return $series instanceof Series
            ? ($this->user()?->can('update', $series) ?? false)
            : ($this->user()?->can('createSeries', $this->route('competition')) ?? false);
    }

    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        $creating = $this->route('competition') instanceof Competition;
        $required = $creating ? 'required' : 'sometimes';

        return [
            'discipline_id' => $creating ? ['required', 'uuid'] : ['prohibited'],
            'date' => [$required, 'date_format:Y-m-d'],
            'start_time' => [$required, 'date_format:H:i'],
            'end_time' => array_filter([$required, 'date_format:H:i', $this->has('start_time') ? 'after:start_time' : null]),
            'capacity' => [$required, 'integer', 'min:1', 'max:4294967295'],
        ];
    }
}
