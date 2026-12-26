<?php

namespace App\Http\Requests;

use App\Repositories\SurnameRepository;
use App\Rules\RepositoryExists;
use Illuminate\Foundation\Http\FormRequest;

class AttachSurnameRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->hasVerifiedEmail() ?? false;
    }

    /** @return array<string, array<mixed>> */
    public function rules(SurnameRepository $surnameRepository): array
    {
        return ['surname_id' => ['bail', 'required', 'integer', new RepositoryExists($surnameRepository->exists(...))]];
    }
}
