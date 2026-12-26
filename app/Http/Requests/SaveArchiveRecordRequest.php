<?php

namespace App\Http\Requests;

use App\Actions\ArchiveRecordSaveCommand;
use App\Rules\ArchiveRecordValidator;
use Illuminate\Validation\Validator;

class SaveArchiveRecordRequest extends ArchiveRecordMutationRequest
{
    protected function validator(ArchiveRecordValidator $archiveRecordValidator): Validator
    {
        $materialId = $this->defaultMaterialId();

        return $archiveRecordValidator->makeValidator(
            $this->validationData(),
            household: $materialId !== null,
            defaultMaterialId: $materialId,
            extraRules: ['save_and_continue' => ['sometimes', 'boolean']],
        );
    }

    public function buildSaveCommand(): ArchiveRecordSaveCommand
    {
        return ArchiveRecordSaveCommand::fromValidated($this->validated());
    }

    protected function defaultMaterialId(): ?int
    {
        return null;
    }
}
