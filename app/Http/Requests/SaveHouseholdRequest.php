<?php

namespace App\Http\Requests;

use App\Concerns\ArchiveRecordValidationRules;
use App\Enums\RecordKind;
use App\Repositories\RevisionMaterialRepository;
use App\Rules\RepositoryExists;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class SaveHouseholdRequest extends ArchiveRecordMutationRequest
{
    use ArchiveRecordValidationRules;

    /** @return array<string, array<mixed>> */
    public function rules(RevisionMaterialRepository $repository): array
    {
        return [
            'save_and_continue' => ['sometimes', 'boolean'],
            'revision_material_id' => ['bail', 'sometimes', 'nullable', 'integer', new RepositoryExists($repository->exists(...))],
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
