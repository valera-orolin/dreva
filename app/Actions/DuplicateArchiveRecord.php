<?php

namespace App\Actions;

use App\Enums\RecordKind;
use RuntimeException;

final class DuplicateArchiveRecord extends RuntimeException
{
    public function __construct(
        public readonly int $recordId,
        public readonly int $sourceId,
        public readonly RecordKind $recordKind,
    ) {
        parent::__construct('An archive record already has this transcription or translation.');
    }
}
