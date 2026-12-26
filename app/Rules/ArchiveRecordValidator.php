<?php

namespace App\Rules;

use App\Actions\ArchiveRecordSaveCommand;
use App\Enums\DateEvent;
use App\Enums\RecordKind;
use Illuminate\Support\Facades\Validator as ValidatorFactory;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class ArchiveRecordValidator
{
    /** @param array<string, mixed> $data */
    public function validateAndBuildSaveCommand(array $data, ?bool $household = null, ?int $defaultMaterialId = null, bool $import = false): ArchiveRecordSaveCommand
    {
        return ArchiveRecordSaveCommand::fromValidated($this->makeValidator($data, $household, $defaultMaterialId, $import)->validate());
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  array<string, array<mixed>>  $extraRules
     */
    public function makeValidator(array $data, ?bool $household = null, ?int $defaultMaterialId = null, bool $import = false, array $extraRules = []): Validator
    {
        $household ??= ($data['record_kind'] ?? null) === RecordKind::RevisionHousehold->value;
        if ($defaultMaterialId !== null) {
            $data['revision_material_id'] ??= $defaultMaterialId;
            $data['record_kind'] ??= RecordKind::RevisionHousehold->value;
        }

        $kind = Rule::enum(RecordKind::class);
        $validator = ValidatorFactory::make($data, [
            ...$extraRules,
            'metric_book_id' => $household ? ['prohibited'] : ['bail', 'required', 'integer', 'min:1'],
            'revision_material_id' => $household ? ['bail', 'required', 'integer', 'min:1'] : ['prohibited'],
            'record_kind' => ['required', 'string', $household ? $kind->only(RecordKind::RevisionHousehold) : $kind->except(RecordKind::RevisionHousehold)],
            'texts' => ['required', 'array:transcription,translation'],
            'texts.transcription' => $import ? ['required', 'string', 'regex:/\S/u'] : ['nullable', 'string'],
            'texts.translation' => $import ? ['required', 'string', 'regex:/\S/u'] : ['nullable', 'string'],
            'dates' => $household ? ['prohibited'] : ['sometimes', 'array', 'list'],
            'dates.*' => ['array:event,year,month,day'],
            'dates.*.event' => ['required', 'string', Rule::enum(DateEvent::class)],
            'dates.*.year' => ['present', 'nullable', 'integer', 'between:1,9999'],
            'dates.*.month' => ['present', 'nullable', 'integer', 'between:1,12'],
            'dates.*.day' => ['present', 'nullable', 'integer', 'between:1,31'],
            'household_number' => $household ? ['nullable', 'string', 'max:255'] : ['prohibited'],
            'note' => ['nullable', 'string'],
            'citation' => $import ? ['required', 'string', 'regex:/\S/u'] : ['nullable', 'string'],
            'confirm_duplicate' => ['sometimes', 'boolean'],
        ], $import ? [
            'required' => 'Поле :attribute абавязковае.',
            'string' => 'Поле :attribute павінна быць тэкстам.',
            'regex' => 'Няправільнае значэнне поля :attribute.',
            'dates.*.*.between' => 'Поле record.dates.:index.date павінна быць сапраўднай датай YYYY-MM-DD.',
        ] : [], $import ? [
            'texts.transcription' => 'record.transcription',
            'texts.translation' => 'record.translation',
            'citation' => 'record.source',
        ] : []);
        $validator->after(fn (Validator $validator) => $this->validateRecordFields($validator, $household, $import));

        return $validator;
    }

    private function validateRecordFields(Validator $validator, bool $household, bool $import): void
    {
        if ($validator->errors()->isNotEmpty()) {
            return;
        }
        $data = $validator->getData();
        /** @var array<string, string|null> $texts */
        $texts = $data['texts'] ?? [];
        if (! $import && ! collect($texts)->contains(fn ($value): bool => is_string($value) && preg_match('/\S/u', $value) === 1)) {
            $validator->errors()->add('texts', 'Патрэбны хаця б адзін непусты тэкставы варыянт.');
        }
        if ($household) {
            return;
        }
        foreach ($data['dates'] ?? [] as $index => $date) {
            foreach (['year', 'month', 'day'] as $component) {
                if (is_string($date[$component]) && preg_match('/\S/u', $date[$component]) !== 1) {
                    $validator->errors()->add("dates.$index.$component", 'Невядомая частка даты павінна быць null.');

                    continue 2;
                }
            }
            if ($date['month'] !== null && $date['day'] !== null && ! checkdate((int) $date['month'], (int) $date['day'], (int) ($date['year'] ?? 2000))) {
                $validator->errors()->add("dates.$index.day", $import
                    ? "Поле record.dates.$index.date павінна быць сапраўднай датай YYYY-MM-DD."
                    : 'Немагчымае спалучэнне дня і месяца.');
            }
        }
    }
}
