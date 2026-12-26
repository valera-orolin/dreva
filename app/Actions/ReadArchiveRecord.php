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
        private ArchiveRecordRepository $archiveRecordRepository,
        private MetricBookRepository $metricBookRepository,
        private RevisionMaterialRepository $revisionMaterialRepository,
    ) {}

    /** @return array{book: MetricBook, record: ArchiveRecord} */
    public function loadRecordInBook(int $bookId, int $recordId): array
    {
        $record = $this->archiveRecordRepository->find($recordId);
        self::ensureRecordBelongsToSource($record, $bookId, null);

        return ['book' => $this->metricBookRepository->withParish($bookId), 'record' => $record];
    }

    /** @return array{material: RevisionMaterial, record: ArchiveRecord} */
    public function loadHouseholdInMaterial(int $materialId, int $recordId): array
    {
        $record = $this->archiveRecordRepository->find($recordId);
        self::ensureRecordBelongsToSource($record, null, $materialId);

        return ['material' => $this->revisionMaterialRepository->withSettlement($materialId), 'record' => $record];
    }

    /** @return Collection<int, MetricBook> */
    public function listMetricBookOptions(): Collection
    {
        return $this->metricBookRepository->options();
    }

    /** @return Collection<int, RevisionMaterial> */
    public function listRevisionMaterialOptions(): Collection
    {
        return $this->revisionMaterialRepository->options();
    }

    public static function ensureRecordBelongsToSource(ArchiveRecord $record, ?int $bookId, ?int $materialId): void
    {
        if (($bookId !== null && $record->metric_book_id !== $bookId)
            || ($materialId !== null && $record->revision_material_id !== $materialId)) {
            throw (new ModelNotFoundException)->setModel(ArchiveRecord::class, [$record->id]);
        }
    }
}
