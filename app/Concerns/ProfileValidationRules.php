<?php

namespace App\Concerns;

use App\Repositories\UserRepository;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

trait ProfileValidationRules
{
    /**
     * Get the validation rules used to validate user profiles.
     *
     * @return array<string, array<int, ValidationRule|array<mixed>|string|Closure>>
     */
    protected function profileRules(UserRepository $userRepository, ?int $userId = null): array
    {
        return [
            'name' => $this->nameRules(),
            'email' => $this->emailRules($userRepository, $userId),
        ];
    }

    /**
     * Get the validation rules used to validate user names.
     *
     * @return array<int, ValidationRule|array<mixed>|string|Closure>
     */
    protected function nameRules(): array
    {
        return ['required', 'string', 'max:255'];
    }

    /**
     * Get the validation rules used to validate user emails.
     *
     * @return array<int, ValidationRule|array<mixed>|string|Closure>
     */
    protected function emailRules(UserRepository $userRepository, ?int $userId = null): array
    {
        return [
            'bail',
            'required',
            'string',
            'email',
            'max:255',
            function (string $attribute, string $value, Closure $fail) use ($userRepository, $userId): void {
                if ($userRepository->emailExists($value, $userId)) {
                    $fail('validation.unique')->translate();
                }
            },
        ];
    }
}
