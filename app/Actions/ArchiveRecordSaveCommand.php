<?php

namespace App\Actions;

use App\Enums\RecordKind;
use Illuminate\Support\Arr;

final readonly class ArchiveRecordSaveCommand
{
    /**
     * @param  positive-int  $sourceId
     * @param  array{transcription?: string, translation?: string}  $texts
     * @param  list<array{event: string, year: int|null, month: int|null, day: int|null}>|null  $dates
     * @param  array{note?: string|null, citation?: string|null, household_number?: string|null}  $metadata
     */
    private function __construct(
        public RecordKind $kind,
        public int $sourceId,
        public array $texts,
        public ?array $dates,
        public array $metadata,
        public bool $confirmDuplicate,
    ) {}

    /** @param array<string, mixed> $data */
    public static function fromValidated(array $data): self
    {
        $kind = RecordKind::from($data['record_kind']);
        $isHousehold = $kind === RecordKind::RevisionHousehold;
        /** @var positive-int $sourceId */
        $sourceId = (int) $data[$isHousehold ? 'revision_material_id' : 'metric_book_id'];

        /** @var array{transcription?: string, translation?: string} $texts */
        $texts = array_filter($data['texts'], self::isNonBlank(...));

        $dates = null;
        if (! $isHousehold && array_key_exists('dates', $data)) {
            $dates = [];
            foreach ($data['dates'] as $date) {
                if (isset($date['year']) || isset($date['month']) || isset($date['day'])) {
                    $dates[] = [
                        'event' => $date['event'],
                        'year' => isset($date['year']) ? (int) $date['year'] : null,
                        'month' => isset($date['month']) ? (int) $date['month'] : null,
                        'day' => isset($date['day']) ? (int) $date['day'] : null,
                    ];
                }
            }
        }

        $metadata = Arr::only($data, ['note', 'citation', ...($isHousehold ? ['household_number'] : [])]);
        foreach (['citation', 'household_number'] as $field) {
            if (array_key_exists($field, $metadata) && ! self::isNonBlank($metadata[$field])) {
                $metadata[$field] = null;
            }
        }

        return new self($kind, $sourceId, $texts, $dates, $metadata, (bool) ($data['confirm_duplicate'] ?? false));
    }

    private static function isNonBlank(?string $value): bool
    {
        return $value !== null && preg_match('/\S/u', $value) === 1;
    }
}
