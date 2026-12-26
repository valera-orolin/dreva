<?php

namespace App\Actions;

use App\Enums\RecordKind;
use App\Repositories\ArchiveRecordRepository;
use App\Repositories\DatabaseTransaction;

class DeleteArchiveRecord
{
    public function __construct(
        private ArchiveRecordRepository $archiveRecordRepository,
        private DatabaseTransaction $transaction,
    ) {}

    public function handle(int $recordId, ?int $bookId = null, ?int $materialId = null): void
    {
        $this->transaction->run(function () use ($recordId, $bookId, $materialId): void {
            $record = $this->archiveRecordRepository->find($recordId, lock: true);
            ReadArchiveRecord::ensureRecordBelongsToSource($record, $bookId, $materialId);
            $this->archiveRecordRepository->delete($record, $record->record_kind === RecordKind::RevisionHousehold->value);
        });
    }
}
