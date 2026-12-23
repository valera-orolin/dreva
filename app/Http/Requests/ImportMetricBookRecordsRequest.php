<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class ImportMetricBookRecordsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->hasVerifiedEmail() ?? false;
    }

    /** @return array<string, array<mixed>> */
    public function rules(): array
    {
        return ['file' => ['required', 'file', 'extensions:json', 'max:10240']];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'file.required' => 'Выберыце JSON-файл.',
            'file.file' => 'Не ўдалося загрузіць файл.',
            'file.extensions' => 'Патрэбны файл з пашырэннем .json.',
            'file.max' => 'Памер файла не павінен перавышаць 10 МБ.',
        ];
    }
}
