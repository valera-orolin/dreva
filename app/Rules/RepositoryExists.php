<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

class RepositoryExists implements ValidationRule
{
    /** @param Closure(int): bool $exists */
    public function __construct(private Closure $exists) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $id = filter_var($value, FILTER_VALIDATE_INT);
        if ($id !== false && ! ($this->exists)($id)) {
            $fail('validation.exists')->translate();
        }
    }
}
