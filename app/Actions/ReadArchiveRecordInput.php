<?php

namespace App\Actions;

use App\Repositories\ArchiveRecordRepository;

class ReadArchiveRecordInput
{
    public function __construct(private ArchiveRecordRepository $records) {}

    /** @return array<string, mixed>|null */
    public function handle(int $id): ?array
    {
        return $this->records->input($id);
    }
}
