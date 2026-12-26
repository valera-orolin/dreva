<?php

namespace App\Actions;

use App\Enums\DateEvent;
use App\Enums\RecordKind;
use App\Models\MetricBook;
use App\Repositories\ArchiveRecordRepository;
use App\Rules\ArchiveRecordValidator;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use JsonException;
use stdClass;

/** @phpstan-type ImportRecord array{type: string, transcription: string, translation: string, source: string, dates: list<array{type: string, date: string}>} */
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

    public function __construct(
        private SaveArchiveRecord $saveArchiveRecord,
        private ArchiveRecordRepository $archiveRecordRepository,
        private ArchiveRecordValidator $archiveRecordValidator,
    ) {}

    /** @return list<ImportRecord> */
    public function previewImportRecords(int $bookId, string $json): array
    {
        [$records] = $this->validateImportRecordsAndBuildCommands($bookId, $json);
        $this->rejectDuplicateImportTexts($records);

        return $records;
    }

    public function handle(int $bookId, string $json): int
    {
        [$records, $saveCommands] = $this->validateImportRecordsAndBuildCommands($bookId, $json);

        return $this->archiveRecordRepository->runWithBookImportLocks($bookId, function (MetricBook $book) use ($records, $saveCommands): int {
            $this->rejectDuplicateImportTexts($records);

            foreach ($saveCommands as $index => $command) {
                try {
                    $this->saveArchiveRecord->saveImportedRecordInLockedBook($command, $book);
                } catch (DuplicateArchiveRecord) {
                    $this->rejectDuplicateImportRecord($index);
                } catch (ValidationException $exception) {
                    $this->rejectInvalidImportRecord($index, $exception->validator->errors()->first());
                }
            }

            return count($records);
        });
    }

    /** @return array{list<ImportRecord>, list<ArchiveRecordSaveCommand>} */
    private function validateImportRecordsAndBuildCommands(int $bookId, string $json): array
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
                $this->rejectInvalidImportRecord($index, 'Патрэбны аб’ект запісу з масівам dates.');
            }
            foreach ($record->dates as $date) {
                if (! $date instanceof stdClass) {
                    $this->rejectInvalidImportRecord($index, 'Кожная дата павінна быць аб’ектам з палямі type і date.');
                }
            }
        }

        unset($decoded);
        $records = json_decode($json, true, flags: JSON_THROW_ON_ERROR);
        $saveCommands = [];
        foreach ($records as $index => $record) {
            $allowedDates = match ($record['type'] ?? null) {
                'birth' => ['birth', 'baptism', 'record'],
                'marriage' => ['marriage', 'record'],
                'death' => ['death', 'burial', 'record'],
                default => [],
            };
            $importRowValidator = Validator::make(['record' => $record], [
                'record' => ['required', 'array:type,transcription,translation,dates,source'],
                'record.type' => ['required', Rule::in(array_keys(self::RECORD_KINDS))],
                'record.dates' => ['present', 'array', 'list'],
                'record.dates.*' => ['required', 'array:type,date'],
                'record.dates.*.type' => ['required', Rule::in($allowedDates)],
                'record.dates.*.date' => ['required', 'string', 'regex:/^(?!0000)\d{4}-\d{2}-\d{2}\z/'],
            ], [
                'required' => 'Поле :attribute абавязковае.',
                'present' => 'Поле :attribute абавязковае.',
                'array' => 'Поле :attribute мае няправільную структуру або лішнія палі.',
                'string' => 'Поле :attribute павінна быць тэкстам.',
                'in' => 'Недапушчальны тып у полі :attribute.',
                'regex' => 'Поле :attribute павінна быць сапраўднай датай YYYY-MM-DD.',
            ]);
            if ($importRowValidator->fails()) {
                $this->rejectInvalidImportRecord($index, $importRowValidator->errors()->first());
            }

            try {
                $saveCommands[] = $this->archiveRecordValidator->validateAndBuildSaveCommand([
                    'metric_book_id' => $bookId,
                    'record_kind' => self::RECORD_KINDS[$record['type']],
                    'texts' => [
                        'transcription' => $record['transcription'] ?? null,
                        'translation' => $record['translation'] ?? null,
                    ],
                    'citation' => $record['source'] ?? null,
                    // The duplicate check runs for the whole batch under the archive table lock.
                    'confirm_duplicate' => true,
                    'dates' => array_map(function (array $date): array {
                        [$year, $month, $day] = array_map('intval', explode('-', $date['date']));

                        return ['event' => self::DATE_EVENTS[$date['type']], 'year' => $year, 'month' => $month, 'day' => $day];
                    }, $record['dates']),
                ], import: true);
            } catch (ValidationException $exception) {
                $this->rejectInvalidImportRecord($index, $exception->validator->errors()->first());
            }
        }

        return [$records, $saveCommands];
    }

    /** @param list<array{transcription: string, translation: string}> $records */
    private function rejectDuplicateImportTexts(array $records): void
    {
        $texts = array_unique(array_merge(array_column($records, 'transcription'), array_column($records, 'translation')));
        $existingTexts = [];
        foreach ($this->archiveRecordRepository->iterateTextsFromMatchingRecords($texts) as $text) {
            $existingTexts[hash('sha256', $text)] = true;
        }

        foreach ($records as $index => $record) {
            $transcription = hash('sha256', $record['transcription']);
            $translation = hash('sha256', $record['translation']);
            if (isset($existingTexts[$transcription]) || isset($existingTexts[$translation])) {
                $this->rejectDuplicateImportRecord($index);
            }
            $existingTexts[$transcription] = true;
            $existingTexts[$translation] = true;
        }
    }

    private function rejectDuplicateImportRecord(int $index): never
    {
        $this->rejectInvalidImportRecord($index, 'Транскрыпцыя ці пераклад ужо існуе (у архіве або раней у гэтым файле).');
    }

    private function rejectInvalidImportRecord(int $index, string $message): never
    {
        throw ValidationException::withMessages(['file' => 'Запіс №'.($index + 1).': '.$message.' Нічога не імпартавана.']);
    }
}
