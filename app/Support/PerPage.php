<?php

namespace App\Support;

use Illuminate\Http\Request;

/** Page size from the query string, kept between 1 and MAX so nobody can ask for the whole table. */
final class PerPage
{
    public const MAX = 100;

    public static function from(Request $request, int $default = 15): int
    {
        $value = filter_var($request->query('per_page'), FILTER_VALIDATE_INT);

        if ($value === false || $value === null) {
            return $default;
        }

        return max(1, min(self::MAX, $value));
    }
}
