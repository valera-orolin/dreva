<?php

namespace App\Repositories;

use Illuminate\Database\QueryException;

final class PostgresConstraint
{
    public static function uniqueKey(QueryException $exception): ?string
    {
        if (($exception->errorInfo[0] ?? null) !== '23505') {
            return null;
        }

        // PDO exposes the PostgreSQL detail as text. Use its key columns, which survive index renames.
        $detail = $exception->errorInfo[2] ?? '';

        return preg_match('/\A[^\r\n]*\R[^\r\n(]*\(([^)\r\n]+)\)=\(/', $detail, $matches) === 1 ? $matches[1] : null;
    }

    public static function isReferenceViolation(QueryException $exception): bool
    {
        return in_array($exception->errorInfo[0] ?? null, ['23001', '23503'], true);
    }
}
