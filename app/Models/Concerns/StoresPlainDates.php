<?php

namespace App\Models\Concerns;

use Illuminate\Support\Carbon;

/**
 * Formats a date value as a plain Y-m-d, so date comparisons, range lookups
 * and unique rules behave the same on every database (SQLite stores the
 * default "Y-m-d 00:00:00" as text).
 */
trait StoresPlainDates
{
    protected static function plainDate(mixed $value): ?string
    {
        return $value === null ? null : Carbon::parse($value)->format('Y-m-d');
    }
}
