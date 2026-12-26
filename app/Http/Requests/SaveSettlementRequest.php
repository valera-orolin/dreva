<?php

namespace App\Http\Requests;

use App\Enums\SettlementType;
use App\Models\Settlement;
use App\Repositories\ParishRepository;
use App\Rules\RepositoryExists;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SaveSettlementRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->hasVerifiedEmail() ?? false;
    }

    /** @return array<string, array<mixed>> */
    public function rules(ParishRepository $parishRepository): array
    {
        $settlement = $this->route('settlement');
        $existingType = $settlement instanceof Settlement ? $settlement->settlement_type : null;
        $typeRule = $existingType !== null && $this->input('settlement_type') === $existingType
            ? Rule::in([$existingType])
            : Rule::enum(SettlementType::class);

        return [
            'name_be' => ['required', 'string', 'max:255'],
            'parish_id' => ['bail', $this->route('settlement') ? 'sometimes' : 'required', 'integer', new RepositoryExists($parishRepository->exists(...))],
            'alternative_names' => ['nullable', 'array', 'list'],
            'alternative_names.*' => ['array:name,language'],
            'alternative_names.*.name' => ['required', 'string', 'max:255'],
            'alternative_names.*.language' => ['nullable', 'string', 'max:255'],
            'settlement_type' => ['nullable', $typeRule],
            'note' => ['nullable', 'string'],
            'confirm_impact' => ['sometimes', 'boolean'],
        ];
    }
}
