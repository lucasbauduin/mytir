<?php

namespace App\Http\Requests\News;

use App\Models\News;
use Illuminate\Foundation\Http\FormRequest;

class NewsRequest extends FormRequest
{
    public function authorize(): bool
    {
        $news = $this->route('news');

        return $news instanceof News
            ? ($this->user()?->can('update', $news) ?? false)
            : ($this->user()?->can('create', News::class) ?? false);
    }

    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        $required = $this->route('news') instanceof News ? 'sometimes' : 'required';

        return [
            'title' => [$required, 'string', 'max:200'],
            'content' => [$required, 'string', 'max:20000'],
        ];
    }
}
