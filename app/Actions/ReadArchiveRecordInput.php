<?php

namespace App\Actions;

use App\Repositories\ArchiveRecordRepository;

class ReadArchiveRecordInput
{
    public function __construct(private ArchiveRecordRepository $archiveRecordRepository) {}

    /** @return array<string, mixed>|null */
    public function handle(int $recordId): ?array
    {
        return $this->archiveRecordRepository->findRecordInput($recordId);
    }
}
