<?php

namespace App\Http\Requests;

use App\Models\MetricBook;
use App\Repositories\MetricBookRepository;
use App\Repositories\ParishRepository;
use App\Rules\RepositoryExists;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class SaveMetricBookRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->hasVerifiedEmail() ?? false;
    }

    /** @return array<string, array<mixed>> */
    public function rules(ParishRepository $parishRepository): array
    {
        return [
            'parish_id' => ['bail', 'required', 'integer', new RepositoryExists($parishRepository->exists(...))],
            'year' => ['required', 'integer', 'between:1,9999'],
            'confirm_impact' => ['sometimes', 'boolean'],
        ];
    }

    /** @return array<callable(Validator): void> */
    public function after(MetricBookRepository $metricBookRepository): array
    {
        return [function (Validator $validator) use ($metricBookRepository): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }
            $book = $this->route('book');
            $bookId = $book instanceof MetricBook ? $book->id : null;
            $existingBook = $metricBookRepository->findByParishAndYear($this->integer('parish_id'), $this->integer('year'), $bookId);
            if ($existingBook !== null) {
                $validator->errors()->add('year', 'Кніга гэтай парафіі за гэты год ужо існуе.');
                $validator->errors()->add('existing_book', route('archive.books.show', $existingBook));
            }
        }];
    }
}
