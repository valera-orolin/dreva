<?php

namespace App\Http\Requests;

use App\Actions\ArchiveRecordSaveCommand;
use App\Rules\ArchiveRecordValidator;
use Illuminate\Validation\Validator;

class SaveArchiveRecordRequest extends ArchiveRecordMutationRequest
{
    protected function validator(ArchiveRecordValidator $archiveValidator): Validator
    {
        $materialId = $this->defaultMaterialId();

        return $archiveValidator->make(
            $this->validationData(),
            household: $materialId !== null,
            defaultMaterialId: $materialId,
            extraRules: ['save_and_continue' => ['sometimes', 'boolean']],
        );
    }

    public function command(): ArchiveRecordSaveCommand
    {
        return ArchiveRecordSaveCommand::fromValidated($this->validated());
    }

    protected function defaultMaterialId(): ?int
    {
        return null;
    }
}
