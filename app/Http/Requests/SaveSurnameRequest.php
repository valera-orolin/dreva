<?php

namespace App\Http\Requests;

use App\Models\Surname;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SaveSurnameRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->hasVerifiedEmail() ?? false;
    }

    protected function prepareForValidation(): void
    {
        $names = [];
        foreach (['be', 'ru', 'pl'] as $language) {
            $value = $this->input('name_'.$language);
            if (is_string($value) || $value === null) {
                $names['name_'.$language] = Surname::spelling($value);
            }
        }
        $this->merge($names);
    }

    /** @return array<string, array<mixed>> */
    public function rules(): array
    {
        $surname = $this->route('surname');
        $surnameId = $surname instanceof Surname ? $surname->id : null;
        $rules = [
            'alternative_names' => ['present', 'array', 'list'],
            'alternative_names.*' => ['array:name,language'],
            'alternative_names.*.name' => ['required', 'string', 'max:255', 'not_regex:/[\r\n\x{0085}\x{2028}\x{2029}]/u'],
            'alternative_names.*.language' => ['nullable', 'string', 'max:255', 'not_regex:/[\r\n]/'],
            'parish_ids' => ['sometimes', 'array', 'list'],
            'parish_ids.*' => ['integer', 'distinct', Rule::exists('parishes', 'id')],
        ];
        foreach (['be', 'ru', 'pl'] as $language) {
            $other = array_diff(['be', 'ru', 'pl'], [$language]);
            $rules['name_'.$language] = ['bail', 'nullable', 'required_without_all:'.implode(',', array_map(fn (string $language): string => 'name_'.$language, $other)), 'string', 'max:255', 'not_regex:/[\r\n\x{0085}\x{2028}\x{2029}]/u', function (string $attribute, mixed $value, \Closure $fail) use ($language, $surnameId): void {
                if (Surname::query()->where('normalized_'.$language, mb_strtolower($value))->when($surnameId !== null, fn ($query) => $query->whereKeyNot($surnameId))->exists()) {
                    $fail('Такое асноўнае напісанне ўжо ёсць у слоўніку. Выберыце існае прозвішча.');
                }
            }];
        }

        return $rules;
    }
}
