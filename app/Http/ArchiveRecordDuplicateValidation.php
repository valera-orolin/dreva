<?php

namespace App\Http;

use App\Actions\DuplicateArchiveRecord;
use App\Enums\RecordKind;
use Illuminate\Validation\ValidationException;

final class ArchiveRecordDuplicateValidation
{
    public static function exception(DuplicateArchiveRecord $duplicate): ValidationException
    {
        $url = $duplicate->recordKind === RecordKind::RevisionHousehold
            ? route('archive.households.show', ['material' => $duplicate->sourceId, 'record' => $duplicate->recordId])
            : route('archive.records.show', ['book' => $duplicate->sourceId, 'record' => $duplicate->recordId]);

        return ValidationException::withMessages(['duplicate' => $url]);
    }
}
