<?php

namespace App\Actions;

use App\Enums\DateEvent;
use App\Enums\RecordKind;
use App\Models\ArchiveRecord;
use App\Models\MetricBook;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use JsonException;
use stdClass;

class ImportMetricBookRecords
{
    private const RECORD_KINDS = [
        'birth' => RecordKind::BirthBaptism->value,
        'marriage' => RecordKind::Marriage->value,
        'death' => RecordKind::DeathBurial->value,
    ];

    private const DATE_EVENTS = [
        'birth' => DateEvent::Birth->value,
        'baptism' => DateEvent::Baptism->value,
        'marriage' => DateEvent::Marriage->value,
        'death' => DateEvent::Death->value,
        'burial' => DateEvent::Burial->value,
        'record' => DateEvent::Unspecified->value,
    ];

    public function __construct(private SaveArchiveRecord $save) {}

    /** @return list<array{type: string, transcription: string, translation: string, source: string, dates: list<array{type: string, date: string}>}> */
    public function preview(string $json): array
    {
        $records = $this->readRecords($json);
        $this->ensureNoDuplicates($records);

        return $records;
    }

    public function handle(MetricBook $book, string $json): int
    {
        $records = $this->readRecords($json);

        return DB::transaction(function () use ($book, $records): int {
            DB::statement('LOCK TABLE archive_records IN SHARE ROW EXCLUSIVE MODE');
            MetricBook::query()->lockForUpdate()->findOrFail($book->id);
            $this->ensureNoDuplicates($records);

            foreach ($records as $index => $record) {
                try {
                    $this->save->handle([
                        'metric_book_id' => $book->id,
                        'record_kind' => self::RECORD_KINDS[$record['type']],
                        'texts' => [
                            'transcription' => $record['transcription'],
                            'translation' => $record['translation'],
                        ],
                        'citation' => $record['source'],
                        'dates' => array_map(function (array $date): array {
                            [$year, $month, $day] = array_map('intval', explode('-', $date['date']));

                            return ['event' => self::DATE_EVENTS[$date['type']], 'year' => $year, 'month' => $month, 'day' => $day];
                        }, $record['dates']),
                    ]);
                } catch (ValidationException $exception) {
                    $message = isset($exception->errors()['duplicate'])
                        ? 'Транскрыпцыя ці пераклад ужо існуе (у архіве або раней у гэтым файле).'
                        : $exception->validator->errors()->first();
                    $this->invalidRecord($index, $message);
                }
            }

            return count($records);
        });
    }

    /** @return list<array{type: string, transcription: string, translation: string, source: string, dates: list<array{type: string, date: string}>}> */
    private function readRecords(string $json): array
    {
        try {
            $decoded = json_decode($json, flags: JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            throw ValidationException::withMessages(['file' => 'Файл змяшчае некарэктны JSON. Нічога не імпартавана.']);
        }
        if (! is_array($decoded) || $decoded === []) {
            throw ValidationException::withMessages(['file' => 'JSON павінен змяшчаць непусты масіў запісаў.']);
        }

        foreach ($decoded as $index => $record) {
            if (! $record instanceof stdClass || ! isset($record->dates) || ! is_array($record->dates)) {
                $this->invalidRecord($index, 'Патрэбны аб’ект запісу з масівам dates.');
            }
            foreach ($record->dates as $date) {
                if (! $date instanceof stdClass) {
                    $this->invalidRecord($index, 'Кожная дата павінна быць аб’ектам з палямі type і date.');
                }
            }
        }

        $records = json_decode($json, true, flags: JSON_THROW_ON_ERROR);
        foreach ($records as $index => $record) {
            $allowedDates = match ($record['type'] ?? null) {
                'birth' => ['birth', 'baptism', 'record'],
                'marriage' => ['marriage', 'record'],
                'death' => ['death', 'burial', 'record'],
                default => [],
            };
            $validator = Validator::make(['record' => $record], [
                'record' => ['required', 'array:type,transcription,translation,dates,source'],
                'record.type' => ['required', Rule::in(array_keys(self::RECORD_KINDS))],
                'record.transcription' => ['required', 'string', 'regex:/\S/u'],
                'record.translation' => ['required', 'string', 'regex:/\S/u'],
                'record.source' => ['required', 'string', 'regex:/\S/u'],
                'record.dates' => ['present', 'array', 'list'],
                'record.dates.*' => ['required', 'array:type,date'],
                'record.dates.*.type' => ['required', Rule::in($allowedDates)],
                'record.dates.*.date' => ['required', 'string', 'date_format:Y-m-d', 'regex:/^(?!0000)\d{4}-\d{2}-\d{2}$/'],
            ], [
                'required' => 'Поле :attribute абавязковае.',
                'present' => 'Поле :attribute абавязковае.',
                'array' => 'Поле :attribute мае няправільную структуру або лішнія палі.',
                'string' => 'Поле :attribute павінна быць тэкстам.',
                'in' => 'Недапушчальны тып у полі :attribute.',
                'regex' => 'Няправільнае значэнне поля :attribute.',
                'date_format' => 'Поле :attribute павінна быць сапраўднай датай YYYY-MM-DD.',
            ]);
            if ($validator->fails()) {
                $this->invalidRecord($index, $validator->errors()->first());
            }
        }

        return $records;
    }

    /** @param list<array{transcription: string, translation: string}> $records */
    private function ensureNoDuplicates(array $records): void
    {
        $texts = array_unique(array_merge(array_column($records, 'transcription'), array_column($records, 'translation')));
        $existingTexts = [];
        foreach (array_chunk($texts, 200) as $chunk) {
            $matches = ArchiveRecord::query()
                ->whereIn('texts->transcription', $chunk)
                ->orWhereIn('texts->translation', $chunk)
                ->get(['texts']);
            foreach ($matches as $match) {
                foreach ($match->texts as $text) {
                    $existingTexts[hash('sha256', $text)] = true;
                }
            }
        }

        foreach ($records as $index => $record) {
            $transcription = hash('sha256', $record['transcription']);
            $translation = hash('sha256', $record['translation']);
            if (isset($existingTexts[$transcription]) || isset($existingTexts[$translation])) {
                $this->invalidRecord($index, 'Транскрыпцыя ці пераклад ужо існуе (у архіве або раней у гэтым файле).');
            }
            $existingTexts[$transcription] = true;
            $existingTexts[$translation] = true;
        }
    }

    private function invalidRecord(int $index, string $message): never
    {
        throw ValidationException::withMessages(['file' => 'Запіс №'.($index + 1).': '.$message.' Нічога не імпартавана.']);
    }
}
