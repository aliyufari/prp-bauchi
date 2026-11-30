<?php

namespace App\Traits;

/** Display location names consistently in uppercase without changing database values. */
trait HasUppercaseLocationName
{
    public function getNameAttribute(mixed $value): mixed
    {
        return is_string($value) ? mb_strtoupper($value, 'UTF-8') : $value;
    }
}
