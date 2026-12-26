<?php

namespace App\Repositories;

use RuntimeException;
use Throwable;

final class DuplicateSurnameSpelling extends RuntimeException
{
    /** @param 'be'|'ru'|'pl' $language */
    public function __construct(public readonly string $language, Throwable $previous)
    {
        parent::__construct('The primary surname spelling is already in use.', previous: $previous);
    }
}
