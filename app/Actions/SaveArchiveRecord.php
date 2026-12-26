<?php

namespace App\Actions;

use App\Enums\RecordKind;
use App\Models\ArchiveRecord;
use App\Models\MetricBook;
use App\Models\RevisionMaterial;
use App\Repositories\ArchiveRecordRepository;
use App\Repositories\DatabaseTransaction;
use App\Repositories\MetricBookRepository;
use App\Repositories\RevisionMaterialRepository;
use App\Rules\ArchiveRecordValidator;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Validation\ValidationException;
use LogicException;

class SaveArchiveRecord
{
    public function __construct(
        private ArchiveRecordRepository $archiveRecordRepository,
        private MetricBookRepository $metricBookRepository,
        private RevisionMaterialRepository $revisionMaterialRepository,
        private DatabaseTransaction $transaction,
        private ArchiveRecordValidator $archiveRecordValidator,
    ) {}

    /** @param ArchiveRecordSaveCommand|array<string, mixed> $command */
    public function saveRecordInBook(ArchiveRecordSaveCommand|array $command, int $bookId, ?int $recordId = null): ArchiveRecord
    {
        return $this->handle(is_array($command) ? $this->archiveRecordValidator->validateAndBuildSaveCommand($command, household: false) : $command, $recordId, bookId: $bookId);
    }

    /** @param ArchiveRecordSaveCommand|array<string, mixed> $command */
    public function saveHouseholdInMaterial(ArchiveRecordSaveCommand|array $command, int $materialId, ?int $recordId = null): ArchiveRecord
    {
        if (is_array($command)) {
            $command = $this->archiveRecordValidator->validateAndBuildSaveCommand([...$command, 'record_kind' => RecordKind::RevisionHousehold->value], household: true, defaultMaterialId: $materialId);
        }

        return $this->handle($command, $recordId, materialId: $materialId);
    }

    /** @param ArchiveRecordSaveCommand|array<string, mixed> $command */
    public function handle(ArchiveRecordSaveCommand|array $command, ?int $recordId = null, ?int $bookId = null, ?int $materialId = null): ArchiveRecord
    {
        if (is_array($command)) {
            $command = $this->archiveRecordValidator->validateAndBuildSaveCommand($command);
        }

        return $this->transaction->run(function () use ($command, $recordId, $bookId, $materialId): ArchiveRecord {
            $currentRecord = $recordId === null ? null : $this->archiveRecordRepository->find($recordId, lock: true);
            if ($currentRecord !== null) {
                ReadArchiveRecord::ensureRecordBelongsToSource($currentRecord, $bookId, $materialId);
            }

            $this->validateSaveSource($command, $currentRecord, $bookId, $materialId);

            return $this->persistRecord($command, $currentRecord);
        });
    }

    /** Save an import row while the import transaction holds the lock on its book. */
    public function saveImportedRecordInLockedBook(ArchiveRecordSaveCommand $command, MetricBook $book): ArchiveRecord
    {
        if ($command->kind === RecordKind::RevisionHousehold || $command->sourceId !== $book->id) {
            throw new LogicException('An imported record must belong to the locked book.');
        }

        return $this->persistRecord($command);
    }

    private function validateSaveSource(ArchiveRecordSaveCommand $command, ?ArchiveRecord $currentRecord, ?int $bookId, ?int $materialId): void
    {
        $isHousehold = $command->kind === RecordKind::RevisionHousehold;
        if ($isHousehold && ! $this->revisionMaterialRepository->exists($command->sourceId)) {
            throw ValidationException::withMessages(['revision_material_id' => 'Выбраная рэвізская казка не існуе.']);
        }
        if (! $isHousehold && ! $this->metricBookRepository->exists($command->sourceId)) {
            throw ValidationException::withMessages(['metric_book_id' => 'Выбраная кніга не існуе.']);
        }
        if ($currentRecord === null && $bookId !== null && ($isHousehold || $command->sourceId !== $bookId)) {
            throw (new ModelNotFoundException)->setModel(MetricBook::class, [$bookId]);
        }
        if ($currentRecord === null && $materialId !== null && (! $isHousehold || $command->sourceId !== $materialId)) {
            throw (new ModelNotFoundException)->setModel(RevisionMaterial::class, [$materialId]);
        }
        if ($currentRecord !== null && ($currentRecord->revision_material_id !== null) !== $isHousehold) {
            throw ValidationException::withMessages(['record_kind' => 'Запіс не можа змяніць тып крыніцы.']);
        }
    }

    private function persistRecord(ArchiveRecordSaveCommand $command, ?ArchiveRecord $currentRecord = null): ArchiveRecord
    {
        if (! $command->confirmDuplicate) {
            $this->rejectDuplicateRecordText($command->texts, $currentRecord?->id);
        }

        $isCreating = $currentRecord === null;
        $currentRecord ??= new ArchiveRecord;
        $isHousehold = $command->kind === RecordKind::RevisionHousehold;
        /** @var positive-int $sourceId */
        $sourceId = $command->sourceId;
        $currentRecord->record_kind = $command->kind->value;
        $currentRecord->metric_book_id = $isHousehold ? null : $sourceId;
        $currentRecord->revision_material_id = $isHousehold ? $sourceId : null;
        $currentRecord->texts = $command->texts;
        $currentRecord->fill($command->metadata);
        if ($isHousehold || $isCreating || $command->dates !== null) {
            $currentRecord->dates = $command->dates ?? [];
        }
        if (! $isHousehold) {
            $currentRecord->household_number = null;
        }
        $this->archiveRecordRepository->save($currentRecord);

        return $currentRecord;
    }

    /** @param array{transcription?: string, translation?: string} $texts */
    private function rejectDuplicateRecordText(array $texts, ?int $recordId): void
    {
        $duplicate = $this->archiveRecordRepository->findFirstRecordWithMatchingText($texts, $recordId);
        if ($duplicate !== null) {
            $sourceId = $duplicate->metric_book_id ?? $duplicate->revision_material_id
                ?? throw new LogicException('A saved archive record must have a source.');

            throw new DuplicateArchiveRecord($duplicate->id, $sourceId, RecordKind::from($duplicate->record_kind));
        }
    }
}
