<?php

namespace App\Support;

use App\Enums\AttendanceStatus;
use InvalidArgumentException;

/**
 * The attendance rules, as pure functions (config company.*):
 * - a check-in after the office start time (09:30) is late,
 * - fewer worked hours than company.half_day_hours (4) is a half day.
 */
class AttendanceRules
{
    public static function officeStart(): string
    {
        return self::normalise((string) config('company.office_start', '09:30'));
    }

    /**
     * present, or late when checked in after the office start time (09:30:00 itself is on time).
     */
    public static function statusAtCheckIn(string $checkIn): AttendanceStatus
    {
        return self::normalise($checkIn) > self::officeStart() ? AttendanceStatus::Late : AttendanceStatus::Present;
    }

    /**
     * Status for a day with both times: half_day under the minimum hours, otherwise present/late.
     */
    public static function statusFor(string $checkIn, string $checkOut): AttendanceStatus
    {
        $minimum = (float) config('company.half_day_hours', 4) * 60;

        return self::workedMinutes($checkIn, $checkOut) < $minimum
            ? AttendanceStatus::HalfDay
            : self::statusAtCheckIn($checkIn);
    }

    /**
     * Minutes between two times of the same day.
     *
     * @throws InvalidArgumentException when check-out is before check-in
     */
    public static function workedMinutes(string $checkIn, string $checkOut): int
    {
        $in = self::toMinutes($checkIn);
        $out = self::toMinutes($checkOut);

        if ($out < $in) {
            throw new InvalidArgumentException('Check-out must be after check-in.');
        }

        return $out - $in;
    }

    /**
     * "9:05" / "09:05" / "09:05:30" → "09:05:30"-style "HH:MM:SS".
     */
    public static function normalise(string $time): string
    {
        $parts = array_map('intval', explode(':', $time)) + [0, 0, 0];

        return sprintf('%02d:%02d:%02d', $parts[0], $parts[1], $parts[2]);
    }

    private static function toMinutes(string $time): int
    {
        [$hours, $minutes] = array_map('intval', explode(':', self::normalise($time)));

        return $hours * 60 + $minutes;
    }
}
