<?php

namespace App\Http\Requests;

use App\Concerns\ArchiveRecordValidationRules;
use App\Enums\RecordKind;
use App\Repositories\MetricBookRepository;
use App\Rules\RepositoryExists;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class SaveArchiveRecordRequest extends ArchiveRecordMutationRequest
{
    use ArchiveRecordValidationRules;

    /** @return array<string, array<mixed>> */
    public function rules(MetricBookRepository $repository): array
    {
        return [
            'save_and_continue' => ['sometimes', 'boolean'],
            'metric_book_id' => ['bail', 'required', 'integer', new RepositoryExists($repository->exists(...))],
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
