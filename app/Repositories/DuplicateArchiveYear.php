<?php

namespace App\Repositories;

use RuntimeException;
use Throwable;

final class DuplicateArchiveYear extends RuntimeException
{
    public function __construct(Throwable $previous)
    {
        parent::__construct('The archive year is already in use.', previous: $previous);
    }
}
