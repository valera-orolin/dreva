<?php

namespace App\Concerns;

use App\Enums\DateEvent;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

trait ArchiveRecordValidationRules
{
    /** @return array<string, array<mixed>> */
    protected function archiveRecordRules(bool $household): array
    {
        return [
            'texts' => ['required', 'array:transcription,translation'],
            'texts.transcription' => ['nullable', 'string'],
            'texts.translation' => ['nullable', 'string'],
            'dates' => $household ? ['prohibited'] : ['sometimes', 'array', 'list'],
            'dates.*' => ['array:event,year,month,day'],
            'dates.*.event' => ['required', Rule::enum(DateEvent::class)],
            'dates.*.year' => ['present', 'nullable', 'integer', 'between:1,9999'],
            'dates.*.month' => ['present', 'nullable', 'integer', 'between:1,12'],
            'dates.*.day' => ['present', 'nullable', 'integer', 'between:1,31'],
            'historical_number' => $household ? ['prohibited'] : ['nullable', 'string', 'max:255'],
            'household_number' => $household ? ['nullable', 'string', 'max:255'] : ['prohibited'],
            'note' => ['nullable', 'string'],
            'citation' => ['nullable', 'string'],
            'confirm_duplicate' => ['sometimes', 'boolean'],
        ];
    }

    protected function validateArchiveRecordFields(Validator $validator): void
    {
        if ($validator->errors()->isNotEmpty()) {
            return;
        }
        $data = $validator->getData();
        /** @var array<string, string|null> $texts */
        $texts = $data['texts'] ?? [];
        if (! collect($texts)->contains(fn ($value): bool => is_string($value) && preg_match('/\S/u', $value) === 1)) {
            $validator->errors()->add('texts', 'Патрэбны хаця б адзін непусты тэкставы варыянт.');
        }
        foreach ($data['dates'] ?? [] as $index => $date) {
            foreach (['year', 'month', 'day'] as $component) {
                if (is_string($date[$component]) && preg_match('/\S/u', $date[$component]) !== 1) {
                    $validator->errors()->add("dates.$index.$component", 'Невядомая частка даты павінна быць null.');

                    continue 2;
                }
            }
            if ($date['month'] !== null && $date['day'] !== null && ! checkdate((int) $date['month'], (int) $date['day'], (int) ($date['year'] ?? 2000))) {
                $validator->errors()->add("dates.$index.day", 'Немагчымае спалучэнне дня і месяца.');
            }
        }
    }
}
