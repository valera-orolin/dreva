<?php

namespace App\Http\Requests;

use App\Repositories\ArchiveRecordRepository;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;

abstract class ArchiveRecordMutationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->hasVerifiedEmail() ?? false;
    }

    /** Preserve the missing-record response when validation stops the request before the action. */
    protected function failedValidation(Validator $validator): void
    {
        /** @var int|null $recordId */
        $recordId = $this->route('record');
        if ($recordId !== null) {
            app(ArchiveRecordRepository::class)->find($recordId);
        }

        parent::failedValidation($validator);
    }
}
