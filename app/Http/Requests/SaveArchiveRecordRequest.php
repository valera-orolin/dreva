<?php

namespace App\Http\Requests;

use App\Concerns\ArchiveRecordValidationRules;
use App\Enums\RecordKind;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class SaveArchiveRecordRequest extends FormRequest
{
    use ArchiveRecordValidationRules;

    public function authorize(): bool
    {
        return $this->user()?->hasVerifiedEmail() ?? false;
    }

    /** @return array<string, array<mixed>> */
    public function rules(): array
    {
        return [
            'save_and_continue' => ['sometimes', 'boolean'],
            'metric_book_id' => ['required', 'integer', 'exists:metric_books,id'],
            'record_kind' => ['required', Rule::in([RecordKind::BirthBaptism->value, RecordKind::Marriage->value, RecordKind::DeathBurial->value])],
            ...$this->archiveRecordRules(false),
        ];
    }

    /** @return array<callable(Validator): void> */
    public function after(): array
    {
        return [fn (Validator $validator) => $this->validateArchiveRecordFields($validator)];
    }
}
