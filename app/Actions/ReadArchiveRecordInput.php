<?php

namespace App\Actions;

use Illuminate\Support\Facades\DB;

class ReadArchiveRecordInput
{
    /** @return array<string, mixed>|null */
    public function handle(int $id): ?array
    {
        $row = DB::table('archive_records as r')
            ->leftJoin('metric_books as b', 'b.id', '=', 'r.metric_book_id')
            ->leftJoin('revision_materials as m', 'm.id', '=', 'r.revision_material_id')
            ->leftJoin('settlements as s', 's.id', '=', 'm.settlement_id')
            ->where('r.id', $id)->whereNull('r.deleted_at')
            ->select(['r.id as archive_record_id', 'r.record_kind', 'r.household_number', 'r.historical_number', 'r.texts', 'r.dates', 'r.note', 'r.citation', 'r.metric_book_id', 'r.revision_material_id', 'b.year as book_year', 'm.year as revision_year', 'm.settlement_id'])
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
