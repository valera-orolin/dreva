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
        private ArchiveRecordRepository $records,
        private MetricBookRepository $books,
        private RevisionMaterialRepository $materials,
        private DatabaseTransaction $transaction,
        private ArchiveRecordValidator $validator,
    ) {}

    /** @param ArchiveRecordSaveCommand|array<string, mixed> $command */
    public function inBook(ArchiveRecordSaveCommand|array $command, int $bookId, ?int $recordId = null): ArchiveRecord
    {
        return $this->handle(is_array($command) ? $this->validator->command($command, household: false) : $command, $recordId, bookId: $bookId);
    }

    /** @param ArchiveRecordSaveCommand|array<string, mixed> $command */
    public function inMaterial(ArchiveRecordSaveCommand|array $command, int $materialId, ?int $recordId = null): ArchiveRecord
    {
        if (is_array($command)) {
            $command = $this->validator->command([...$command, 'record_kind' => RecordKind::RevisionHousehold->value], household: true, defaultMaterialId: $materialId);
        }

        return $this->handle($command, $recordId, materialId: $materialId);
    }

    /** @param ArchiveRecordSaveCommand|array<string, mixed> $command */
    public function handle(ArchiveRecordSaveCommand|array $command, ?int $recordId = null, ?int $bookId = null, ?int $materialId = null): ArchiveRecord
    {
        if (is_array($command)) {
            $command = $this->validator->command($command);
        }

        return $this->transaction->run(function () use ($command, $recordId, $bookId, $materialId): ArchiveRecord {
            $current = $recordId === null ? null : $this->records->find($recordId, lock: true);
            if ($current !== null) {
                ReadArchiveRecord::ensureSource($current, $bookId, $materialId);
            }

            $this->validateSource($command, $current, $bookId, $materialId);

            return $this->persist($command, $current);
        });
    }

    /** Save an import row while the import transaction holds the lock on its book. */
    public function inLockedBook(ArchiveRecordSaveCommand $command, MetricBook $book): ArchiveRecord
    {
        if ($command->kind === RecordKind::RevisionHousehold || $command->sourceId !== $book->id) {
            throw new LogicException('An imported record must belong to the locked book.');
        }

        return $this->persist($command);
    }

    private function validateSource(ArchiveRecordSaveCommand $command, ?ArchiveRecord $current, ?int $bookId, ?int $materialId): void
    {
        $household = $command->kind === RecordKind::RevisionHousehold;
        if ($household && ! $this->materials->exists($command->sourceId)) {
            throw ValidationException::withMessages(['revision_material_id' => 'Выбраная рэвізская казка не існуе.']);
        }
        if (! $household && ! $this->books->exists($command->sourceId)) {
            throw ValidationException::withMessages(['metric_book_id' => 'Выбраная кніга не існуе.']);
        }
        if ($current === null && $bookId !== null && ($household || $command->sourceId !== $bookId)) {
            throw (new ModelNotFoundException)->setModel(MetricBook::class, [$bookId]);
        }
        if ($current === null && $materialId !== null && (! $household || $command->sourceId !== $materialId)) {
            throw (new ModelNotFoundException)->setModel(RevisionMaterial::class, [$materialId]);
        }
        if ($current !== null && ($current->revision_material_id !== null) !== $household) {
            throw ValidationException::withMessages(['record_kind' => 'Запіс не можа змяніць тып крыніцы.']);
        }
    }

    private function persist(ArchiveRecordSaveCommand $command, ?ArchiveRecord $current = null): ArchiveRecord
    {
        if (! $command->confirmDuplicate) {
            $this->ensureNoDuplicate($command->texts, $current?->id);
        }

        $creating = $current === null;
        $current ??= new ArchiveRecord;
        $household = $command->kind === RecordKind::RevisionHousehold;
        /** @var positive-int $sourceId */
        $sourceId = $command->sourceId;
        $current->record_kind = $command->kind->value;
        $current->metric_book_id = $household ? null : $sourceId;
        $current->revision_material_id = $household ? $sourceId : null;
        $current->texts = $command->texts;
        $current->fill($command->metadata);
        if ($household || $creating || $command->dates !== null) {
            $current->dates = $command->dates ?? [];
        }
        if (! $household) {
            $current->household_number = null;
        }
        $this->records->save($current);

        return $current;
    }

    /** @param array{transcription?: string, translation?: string} $texts */
    private function ensureNoDuplicate(array $texts, ?int $recordId): void
    {
        $duplicate = $this->records->firstDuplicate($texts, $recordId);
        if ($duplicate !== null) {
            $sourceId = $duplicate->metric_book_id ?? $duplicate->revision_material_id
                ?? throw new LogicException('A saved archive record must have a source.');

            throw new DuplicateArchiveRecord($duplicate->id, $sourceId, RecordKind::from($duplicate->record_kind));
        }
    }
}
