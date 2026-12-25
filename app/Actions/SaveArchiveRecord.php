<?php

namespace App\Actions;

use App\Concerns\ArchiveRecordValidationRules;
use App\Enums\RecordKind;
use App\Models\ArchiveRecord;
use App\Models\MetricBook;
use App\Models\RevisionMaterial;
use App\Repositories\ArchiveRecordRepository;
use App\Repositories\DatabaseTransaction;
use App\Repositories\MetricBookRepository;
use App\Repositories\RevisionMaterialRepository;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class SaveArchiveRecord
{
    use ArchiveRecordValidationRules;

    public function __construct(
        private ArchiveRecordRepository $records,
        private MetricBookRepository $books,
        private RevisionMaterialRepository $materials,
        private DatabaseTransaction $transaction,
    ) {}

    /** @param array<string, mixed> $data */
    public function inBook(array $data, int $bookId, ?int $recordId = null): ArchiveRecord
    {
        if ($recordId === null && (int) $data['metric_book_id'] !== $bookId) {
            throw (new ModelNotFoundException)->setModel(MetricBook::class, [$bookId]);
        }

        return $this->handle($data, $recordId, bookId: $bookId);
    }

    /** @param array<string, mixed> $data */
    public function inMaterial(array $data, int $materialId, ?int $recordId = null): ArchiveRecord
    {
        $targetId = (int) ($data['revision_material_id'] ?? $materialId);
        if ($recordId === null && $targetId !== $materialId) {
            throw (new ModelNotFoundException)->setModel(RevisionMaterial::class, [$materialId]);
        }

        return $this->handle([
            ...$data, 'revision_material_id' => $targetId, 'record_kind' => RecordKind::RevisionHousehold->value,
        ], $recordId, materialId: $materialId);
    }

    /** @param array<string, mixed> $data */
    public function handle(array $data, ?int $recordId = null, ?int $bookId = null, ?int $materialId = null): ArchiveRecord
    {
        $validator = Validator::make($data, [
            ...$this->archiveRecordRules(($data['record_kind'] ?? null) === RecordKind::RevisionHousehold->value),
            'metric_book_id' => ['nullable', 'integer', 'min:1'],
            'revision_material_id' => ['nullable', 'integer', 'min:1'],
            'record_kind' => ['required', Rule::enum(RecordKind::class)],
        ]);
        $validator->after(fn ($validator) => $this->validateArchiveRecordFields($validator));
        $validator->validate();

        return $this->transaction->run(function () use ($data, $recordId, $bookId, $materialId): ArchiveRecord {
            $current = $recordId === null ? new ArchiveRecord : $this->records->find($recordId, lock: true);
            if ($recordId !== null) {
                ReadArchiveRecord::ensureSource($current, $bookId, $materialId);
            }

            [$metricBookId, $revisionMaterialId, $recordKind] = $this->validateSource($data, $recordId === null ? null : $current);

            $texts = array_filter(array_intersect_key($data['texts'] ?? [], ['transcription' => true, 'translation' => true]), fn ($value) => is_string($value) && preg_match('/\S/u', $value) === 1);
            if (! ($data['confirm_duplicate'] ?? false)) {
                $this->ensureNoDuplicate($texts, $recordId);
            }

            $current->fill(collect($data)->only(['record_kind', 'note'])->all());
            $current->metric_book_id = $metricBookId;
            $current->revision_material_id = $revisionMaterialId;
            $this->fillRecordContent($current, $data, $texts, $recordKind, $recordId === null);
            $this->records->save($current);

            return $current;
        });
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{positive-int|null, positive-int|null, RecordKind}
     */
    private function validateSource(array $data, ?ArchiveRecord $current): array
    {
        $metricBookId = isset($data['metric_book_id']) ? (int) $data['metric_book_id'] : null;
        $revisionMaterialId = isset($data['revision_material_id']) ? (int) $data['revision_material_id'] : null;
        if (($metricBookId !== null && $metricBookId < 1) || ($revisionMaterialId !== null && $revisionMaterialId < 1)) {
            throw ValidationException::withMessages(['record_kind' => 'Крыніца запісу павінна мець дадатны ідэнтыфікатар.']);
        }
        $recordKind = RecordKind::tryFrom((string) ($data['record_kind'] ?? ''));
        if ($recordKind === null || (($metricBookId === null) === ($revisionMaterialId === null))) {
            throw ValidationException::withMessages(['record_kind' => 'Запіс павінен мець роўна адну крыніцу і вядомы тып.']);
        }
        if ($metricBookId !== null) {
            if (! in_array($recordKind, [RecordKind::BirthBaptism, RecordKind::Marriage, RecordKind::DeathBurial], true)) {
                throw ValidationException::withMessages(['record_kind' => 'Метрычны акт павінен мець метрычны тып.']);
            }
            if (! $this->books->exists($metricBookId)) {
                throw ValidationException::withMessages(['metric_book_id' => 'Выбраная кніга не існуе.']);
            }
        } else {
            if ($recordKind !== RecordKind::RevisionHousehold) {
                throw ValidationException::withMessages(['record_kind' => 'Рэвізскі запіс павінен быць дваром.']);
            }
            if (! $this->materials->exists($revisionMaterialId)) {
                throw ValidationException::withMessages(['revision_material_id' => 'Выбраная рэвізская казка не існуе.']);
            }
        }
        if ($current !== null && ($current->metric_book_id !== null) !== ($metricBookId !== null)) {
            throw ValidationException::withMessages(['record_kind' => 'Запіс не можа змяніць тып крыніцы.']);
        }

        return [$metricBookId, $revisionMaterialId, $recordKind];
    }

    /** @param array{transcription?: string, translation?: string} $texts */
    private function ensureNoDuplicate(array $texts, ?int $recordId): void
    {
        $duplicate = $this->records->firstDuplicate($texts, $recordId);
        if ($duplicate !== null) {
            $url = $duplicate->metric_book_id !== null
                ? route('archive.records.show', ['book' => $duplicate->metric_book_id, 'record' => $duplicate->id])
                : route('archive.households.show', ['material' => $duplicate->revision_material_id, 'record' => $duplicate->id]);
            throw ValidationException::withMessages(['duplicate' => $url]);
        }
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  array{transcription?: string, translation?: string}  $texts
     */
    private function fillRecordContent(ArchiveRecord $current, array $data, array $texts, RecordKind $recordKind, bool $creating): void
    {
        if ($recordKind === RecordKind::RevisionHousehold) {
            $current->dates = [];
            if ($creating || array_key_exists('household_number', $data)) {
                $current->household_number = isset($data['household_number']) && preg_match('/\S/u', $data['household_number']) === 1 ? $data['household_number'] : null;
            }
        } else {
            $current->household_number = null;
        }
        if ($recordKind !== RecordKind::RevisionHousehold && ($creating || array_key_exists('dates', $data))) {
            /** @var list<array{event: string, year: int|string|null, month: int|string|null, day: int|string|null}> $dates */
            $dates = $data['dates'] ?? [];
            $current->dates = array_map(fn (array $date): array => [
                'event' => $date['event'],
                'year' => isset($date['year']) ? (int) $date['year'] : null,
                'month' => isset($date['month']) ? (int) $date['month'] : null,
                'day' => isset($date['day']) ? (int) $date['day'] : null,
            ], array_values(array_filter($dates, fn (array $date): bool => isset($date['year']) || isset($date['month']) || isset($date['day']))));
        }
        $current->texts = $texts;
        if ($creating || array_key_exists('citation', $data)) {
            $current->citation = isset($data['citation']) && preg_match('/\S/u', $data['citation']) === 1 ? $data['citation'] : null;
        }
    }
}
