<?php

namespace App\Repositories;

use App\Models\ArchiveRecord;
use App\Models\MetricBook;
use Closure;
use Illuminate\Support\Facades\DB;

class ArchiveRecordRepository
{
    public function __construct(private MetricBookRepository $metricBookRepository) {}

    public function find(int $id, bool $lock = false): ArchiveRecord
    {
        return ArchiveRecord::query()->when($lock, fn ($query) => $query->lockForUpdate())->findOrFail($id);
    }

    public function save(ArchiveRecord $record): void
    {
        $record->save();
    }

    public function delete(ArchiveRecord $record, bool $permanently): void
    {
        if ($permanently) {
            $record->forceDelete();
        } else {
            $record->delete();
        }
    }

    /** @param array{transcription?: string, translation?: string} $texts */
    public function findFirstRecordWithMatchingText(array $texts, ?int $exceptId): ?ArchiveRecord
    {
        if ($texts === []) {
            return null;
        }

        return ArchiveRecord::query()
            ->when($exceptId !== null, fn ($query) => $query->whereKeyNot($exceptId))
            ->where(function ($query) use ($texts): void {
                foreach (['transcription', 'translation'] as $variant) {
                    foreach ($texts as $text) {
                        $query->orWhere('texts->'.$variant, $text);
                    }
                }
            })->orderBy('id')->first();
    }

    /**
     * @param  array<int, string>  $texts
     * @return iterable<string>
     */
    public function iterateTextsFromMatchingRecords(array $texts): iterable
    {
        foreach (array_chunk($texts, 200) as $chunk) {
            $matches = ArchiveRecord::query()
                ->whereIn('texts->transcription', $chunk)
                ->orWhereIn('texts->translation', $chunk)
                ->get(['texts']);
            foreach ($matches as $match) {
                yield from $match->texts;
            }
        }
    }

    /** @param Closure(MetricBook): int $import */
    public function runWithBookImportLocks(int $bookId, Closure $import): int
    {
        return DB::transaction(function () use ($bookId, $import): int {
            DB::statement('LOCK TABLE archive_records IN SHARE ROW EXCLUSIVE MODE');

            return $import($this->metricBookRepository->find($bookId, lock: true));
        });
    }

    /** @return array<string, mixed>|null */
    public function findRecordInput(int $id): ?array
    {
        $row = DB::table('archive_records as r')
            ->leftJoin('metric_books as b', 'b.id', '=', 'r.metric_book_id')
            ->leftJoin('revision_materials as m', 'm.id', '=', 'r.revision_material_id')
            ->leftJoin('settlements as s', 's.id', '=', 'm.settlement_id')
            ->where('r.id', $id)->whereNull('r.deleted_at')
            ->select(['r.id as archive_record_id', 'r.record_kind', 'r.household_number', 'r.texts', 'r.dates', 'r.note', 'r.citation', 'r.metric_book_id', 'r.revision_material_id', 'b.year as book_year', 'm.year as revision_year', 'm.settlement_id'])
            ->selectRaw('COALESCE(b.parish_id, s.parish_id) AS parish_id')->first();
        if ($row === null) {
            return null;
        }
        $input = (array) $row;
        $input['texts'] = json_decode($input['texts'], true, flags: JSON_THROW_ON_ERROR);
        $input['dates'] = json_decode($input['dates'], true, flags: JSON_THROW_ON_ERROR);

        return $input;
    }
}
