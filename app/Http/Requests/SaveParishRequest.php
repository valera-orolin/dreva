<?php

namespace App\Http\Requests;

use App\Enums\Confession;
use App\Models\Parish;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SaveParishRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->hasVerifiedEmail() ?? false;
    }

    /** @return array<string, array<mixed>> */
    public function rules(): array
    {
        $parish = $this->route('parish');
        $existingConfessions = $parish instanceof Parish ? $parish->confessions ?? [] : [];

        return [
            'name_be' => ['required', 'string', 'max:255'],
            'alternative_names' => ['nullable', 'array', 'list'],
            'alternative_names.*' => ['array:name,language'],
            'alternative_names.*.name' => ['required', 'string', 'max:255'],
            'alternative_names.*.language' => ['nullable', 'string', 'max:255'],
            'confessions' => ['nullable', 'array', 'list'],
            'confessions.*' => ['array:confession,from_year'],
            'confessions.*.confession' => ['required', Rule::in([...array_column(Confession::cases(), 'value'), ...array_column($existingConfessions, 'confession')])],
            'confessions.*.from_year' => ['nullable', 'integer', 'between:1,9999'],
            'note' => ['nullable', 'string'],
        ];
    }
}
