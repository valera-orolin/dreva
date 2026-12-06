<?php

namespace App\Http\Requests;

use App\Models\RevisionMaterial;
use App\Models\Settlement;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class SaveRevisionMaterialRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->hasVerifiedEmail() ?? false;
    }

    /** @return array<string, array<mixed>> */
    public function rules(): array
    {
        return [
            'settlement_id' => ['sometimes', 'integer', 'exists:settlements,id'],
            'year' => ['nullable', 'integer', 'between:1,9999'],
        ];
    }

    /** @return array<callable(Validator): void> */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }
            $material = $this->route('material');
            $settlement = $this->route('settlement');
            $settlementId = $material instanceof RevisionMaterial
                ? $material->settlement_id
                : ($settlement instanceof Settlement ? $settlement->id : null);
            $materialId = $material instanceof RevisionMaterial ? $material->id : null;
            $year = $this->input('year', $material instanceof RevisionMaterial ? $material->year : null);
            if (RevisionMaterial::query()
                ->where('settlement_id', $settlementId)
                ->where('year', $year)
                ->when($materialId !== null, fn ($query) => $query->whereKeyNot($materialId))
                ->exists()) {
                $validator->errors()->add('year', $year === null
                    ? 'Рэвізская казка гэтага населенага пункта без пазначанага года ўжо існуе.'
                    : 'Рэвізская казка гэтага населенага пункта за гэты год ужо існуе.');
            }
        }];
    }
}
