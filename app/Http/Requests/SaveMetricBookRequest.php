<?php

namespace App\Http\Requests;

use App\Models\MetricBook;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class SaveMetricBookRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->hasVerifiedEmail() ?? false;
    }

    /** @return array<string, array<mixed>> */
    public function rules(): array
    {
        return [
            'parish_id' => ['required', 'integer', 'exists:parishes,id'],
            'year' => ['required', 'integer', 'between:1,9999'],
            'confirm_impact' => ['sometimes', 'boolean'],
        ];
    }

    /** @return array<callable(Validator): void> */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }
            $book = $this->route('book');
            $bookId = $book instanceof MetricBook ? $book->id : null;
            $existing = MetricBook::query()
                ->where('parish_id', $this->integer('parish_id'))
                ->where('year', $this->integer('year'))
                ->when($bookId !== null, fn ($query) => $query->whereKeyNot($bookId))
                ->first();
            if ($existing !== null) {
                $validator->errors()->add('year', 'Кніга гэтай парафіі за гэты год ужо існуе.');
                $validator->errors()->add('existing_book', route('archive.books.show', $existing));
            }
        }];
    }
}
