<?php

namespace App\Services;

use App\Repositories\Contracts\HolidayRepositoryInterface;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Carbon\CarbonPeriod;
use InvalidArgumentException;

/**
 * Counts working days: every day that is neither a weekly day off
 * (config company.weekend_days, default Saturday and Sunday) nor a company holiday.
 * Used for leave days and the monthly attendance summary.
 */
class WorkingDayCalculator
{
    /** Longest range counted in one call, so a request cannot loop over centuries. */
    public const MAX_RANGE_DAYS = 366;

    public function __construct(
        private readonly HolidayRepositoryInterface $holidays,
    ) {}

    /**
     * @return list<int> ISO day numbers (1 = Monday ... 7 = Sunday)
     */
    public function weekendDays(): array
    {
        return array_values(array_map('intval', (array) config('company.weekend_days', [6, 7])));
    }

    public function isWeekend(CarbonInterface $date): bool
    {
        return in_array($date->dayOfWeekIso, $this->weekendDays(), true);
    }

    public function isWorkingDay(CarbonInterface $date): bool
    {
        if ($this->isWeekend($date)) {
            return false;
        }

        $day = $date->format('Y-m-d');

        return $this->holidays->namesBetween($day, $day) === [];
    }

    /**
     * Working days from $start to $end, both inclusive, with the days skipped and why.
     *
     * @return array{working_days: int, calendar_days: int, weekend_days: list<string>, holidays: array<string, string>}
     *
     * @throws InvalidArgumentException when $end is before $start or the range is too long
     */
    public function breakdown(CarbonInterface $start, CarbonInterface $end): array
    {
        $start = CarbonImmutable::parse($start->format('Y-m-d'));
        $end = CarbonImmutable::parse($end->format('Y-m-d'));

        if ($end->lt($start)) {
            throw new InvalidArgumentException('The end date must be on or after the start date.');
        }

        if ($start->diffInDays($end) + 1 > self::MAX_RANGE_DAYS) {
            throw new InvalidArgumentException('The range can be at most '.self::MAX_RANGE_DAYS.' days.');
        }

        $holidays = $this->holidays->namesBetween($start->format('Y-m-d'), $end->format('Y-m-d'));
        $weekends = [];
        $holidaysOnWorkdays = [];
        $working = 0;
        $calendar = 0;

        foreach (CarbonPeriod::create($start, $end) as $day) {
            $calendar++;
            $date = $day->format('Y-m-d');

            if ($this->isWeekend($day)) {
                $weekends[] = $date;
            } elseif (isset($holidays[$date])) {
                $holidaysOnWorkdays[$date] = $holidays[$date];
            } else {
                $working++;
            }
        }

        return [
            'working_days' => $working,
            'calendar_days' => $calendar,
            'weekend_days' => $weekends,
            'holidays' => $holidaysOnWorkdays,
        ];
    }

    /**
     * Working days from $start to $end, both inclusive.
     */
    public function countBetween(CarbonInterface $start, CarbonInterface $end): int
    {
        return $this->breakdown($start, $end)['working_days'];
    }

    public function workingDaysInMonth(int $year, int $month): int
    {
        $first = CarbonImmutable::create($year, $month, 1);

        return $this->countBetween($first, $first->endOfMonth());
    }
}
