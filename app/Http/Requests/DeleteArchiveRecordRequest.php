<?php

namespace App\Http\Requests;

class DeleteArchiveRecordRequest extends ArchiveRecordMutationRequest
{
    /** @return array<string, array<mixed>> */
    public function rules(): array
    {
        return ['confirmed' => ['required', 'accepted']];
    }
}
