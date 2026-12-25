<?php

namespace App\Repositories;

use Closure;
use Illuminate\Support\Facades\DB;

class DatabaseTransaction
{
    /**
     * @template TResult
     *
     * @param  Closure(): TResult  $operation
     * @return TResult
     */
    public function run(Closure $operation): mixed
    {
        return DB::transaction($operation);
    }
}
