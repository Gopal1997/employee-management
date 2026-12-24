<?php

namespace App\Support;

/**
 * Small CSV helpers shared by the employee import and export.
 */
class Csv
{
    /**
     * Columns of the import file, in template order. The export uses the same
     * columns plus a few read-only ones, so an export can be edited and re-imported.
     */
    public const IMPORT_HEADERS = [
        'name', 'email', 'department_code', 'designation', 'phone', 'date_of_joining', 'salary', 'manager_email',
    ];

    public const REQUIRED_IMPORT_HEADERS = ['name', 'email', 'designation', 'date_of_joining', 'salary'];

    public const EXPORT_HEADERS = [
        'employee_code', 'name', 'email', 'role', 'department_code', 'designation', 'phone',
        'date_of_joining', 'salary', 'status', 'manager_email',
    ];

    /**
     * Protect against CSV (formula) injection: a cell starting with = + - @ or a
     * tab / carriage return is run as a formula by Excel and similar tools.
     * Such cells get a leading apostrophe. Plain numbers and phone numbers
     * (e.g. +91 98765 43210, -15.5) are left alone.
     */
    public static function escape(mixed $value): string
    {
        $value = (string) $value;

        if ($value === '' || ! in_array($value[0], ['=', '+', '-', '@', "\t", "\r"], true)) {
            return $value;
        }

        if (preg_match('/^[+-][0-9][0-9\s().-]*$/', $value)) {
            return $value;
        }

        return "'".$value;
    }

    /**
     * Normalise a header row: trim, lower-case and remove a UTF-8 BOM (added by Excel).
     *
     * @param  list<string|null>  $row
     * @return list<string>
     */
    public static function normaliseHeaders(array $row): array
    {
        if (isset($row[0])) {
            $row[0] = preg_replace('/^\xEF\xBB\xBF/', '', $row[0]);
        }

        return array_map(fn ($header) => strtolower(trim((string) $header)), $row);
    }

    /**
     * True when every cell of the row is empty (e.g. a trailing blank line).
     *
     * @param  list<string|null>  $row
     */
    public static function isBlankRow(array $row): bool
    {
        return trim(implode('', array_map('strval', $row))) === '';
    }
}
