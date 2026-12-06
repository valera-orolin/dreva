<?php

namespace App\Actions;

use App\Enums\RecordKind;
use App\Models\ArchiveRecord;
use Illuminate\Support\Facades\DB;

class DeleteArchiveRecord
{
    public function handle(ArchiveRecord $record): void
    {
        DB::transaction(function () use ($record): void {
            $current = ArchiveRecord::query()->lockForUpdate()->findOrFail($record->id);
            if ($current->record_kind === RecordKind::RevisionHousehold->value) {
                $current->forceDelete();
            } else {
                $current->delete();
            }
        });
    }
}
