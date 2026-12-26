<?php

namespace App\Repositories;

use RuntimeException;
use Throwable;

final class ArchiveSourceInUse extends RuntimeException
{
    public function __construct(Throwable $previous)
    {
        parent::__construct('The archive source is still referenced.', previous: $previous);
    }
}
