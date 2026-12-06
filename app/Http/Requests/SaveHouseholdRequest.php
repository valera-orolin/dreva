<?php

namespace App\Http\Requests;

use App\Concerns\ArchiveRecordValidationRules;
use App\Enums\RecordKind;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class SaveHouseholdRequest extends FormRequest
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
            'revision_material_id' => ['sometimes', 'nullable', 'integer', 'exists:revision_materials,id'],
            'record_kind' => ['sometimes', 'nullable', Rule::in([RecordKind::RevisionHousehold->value])],
            ...$this->archiveRecordRules(true),
        ];
    }

    /** @return array<callable(Validator): void> */
    public function after(): array
    {
        return [fn (Validator $validator) => $this->validateArchiveRecordFields($validator)];
    }
}
