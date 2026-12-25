<?php

namespace App\Actions;

use App\Models\ArchiveRecord;
use App\Models\MetricBook;
use App\Models\RevisionMaterial;
use App\Repositories\ArchiveRecordRepository;
use App\Repositories\MetricBookRepository;
use App\Repositories\RevisionMaterialRepository;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\ModelNotFoundException;

class ReadArchiveRecord
{
    public function __construct(
        private ArchiveRecordRepository $records,
        private MetricBookRepository $books,
        private RevisionMaterialRepository $materials,
    ) {}

    /** @return array{book: MetricBook, record: ArchiveRecord} */
    public function inBook(int $bookId, int $recordId): array
    {
        $record = $this->records->find($recordId);
        self::ensureSource($record, $bookId, null);

        return ['book' => $this->books->withParish($bookId), 'record' => $record];
    }

    /** @return array{material: RevisionMaterial, record: ArchiveRecord} */
    public function inMaterial(int $materialId, int $recordId): array
    {
        $record = $this->records->find($recordId);
        self::ensureSource($record, null, $materialId);

        return ['material' => $this->materials->withSettlement($materialId), 'record' => $record];
    }

    /** @return Collection<int, MetricBook> */
    public function books(): Collection
    {
        return $this->books->options();
    }

    /** @return Collection<int, RevisionMaterial> */
    public function materials(): Collection
    {
        return $this->materials->options();
    }

    public static function ensureSource(ArchiveRecord $record, ?int $bookId, ?int $materialId): void
    {
        if (($bookId !== null && $record->metric_book_id !== $bookId)
            || ($materialId !== null && $record->revision_material_id !== $materialId)) {
            throw (new ModelNotFoundException)->setModel(ArchiveRecord::class, [$record->id]);
        }
    }
}
