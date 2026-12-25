<?php

namespace Tests\Unit\Services;

use App\Repositories\Contracts\HolidayRepositoryInterface;
use App\Services\WorkingDayCalculator;
use Carbon\CarbonImmutable;
use InvalidArgumentException;
use Mockery;
use Mockery\MockInterface;
use Tests\TestCase;

/**
 * Unit tests: the holiday repository is mocked, so no database is used.
 * December 2026: the 1st is a Tuesday, the 25th (Christmas) a Friday.
 */
class WorkingDayCalculatorTest extends TestCase
{
    /** @var HolidayRepositoryInterface&MockInterface */
    private HolidayRepositoryInterface $holidays;

    private WorkingDayCalculator $calculator;

    protected function setUp(): void
    {
        parent::setUp();

        config(['company.weekend_days' => [6, 7]]);
        $this->holidays = Mockery::mock(HolidayRepositoryInterface::class);
        $this->calculator = new WorkingDayCalculator($this->holidays);
    }

    /**
     * @param  array<string, string>  $holidays
     */
    private function withHolidays(array $holidays = []): void
    {
        $this->holidays->shouldReceive('namesBetween')->andReturnUsing(
            fn (string $start, string $end) => array_filter(
                $holidays,
                fn (string $date) => $date >= $start && $date <= $end,
                ARRAY_FILTER_USE_KEY,
            ),
        );
    }

    private function days(string $start, string $end): int
    {
        return $this->calculator->countBetween(CarbonImmutable::parse($start), CarbonImmutable::parse($end));
    }

    public function test_monday_to_friday_is_five_days(): void
    {
        $this->withHolidays();

        $this->assertSame(5, $this->days('2026-12-14', '2026-12-18'));
    }

    public function test_a_range_over_a_weekend_skips_saturday_and_sunday(): void
    {
        $this->withHolidays();

        $this->assertSame(2, $this->days('2026-12-18', '2026-12-21')); // Fri to Mon
        $this->assertSame(0, $this->days('2026-12-19', '2026-12-20')); // Sat to Sun
    }

    public function test_a_holiday_inside_the_range_is_skipped(): void
    {
        $this->withHolidays(['2026-12-25' => 'Christmas']);

        $breakdown = $this->calculator->breakdown(CarbonImmutable::parse('2026-12-21'), CarbonImmutable::parse('2026-12-31'));

        $this->assertSame(8, $breakdown['working_days']);
        $this->assertSame(11, $breakdown['calendar_days']);
        $this->assertSame(['2026-12-26', '2026-12-27'], $breakdown['weekend_days']);
        $this->assertSame(['2026-12-25' => 'Christmas'], $breakdown['holidays']);
    }

    public function test_a_single_day_on_a_holiday_is_zero_days(): void
    {
        $this->withHolidays(['2026-12-25' => 'Christmas']);

        $this->assertSame(0, $this->days('2026-12-25', '2026-12-25'));
        $this->assertFalse($this->calculator->isWorkingDay(CarbonImmutable::parse('2026-12-25')));
        $this->assertTrue($this->calculator->isWorkingDay(CarbonImmutable::parse('2026-12-24')));
    }

    public function test_a_holiday_on_a_weekend_is_counted_once_as_weekend(): void
    {
        $this->withHolidays(['2026-12-26' => 'Boxing Day']); // Saturday

        $breakdown = $this->calculator->breakdown(CarbonImmutable::parse('2026-12-26'), CarbonImmutable::parse('2026-12-28'));

        $this->assertSame(1, $breakdown['working_days']);
        $this->assertSame([], $breakdown['holidays']);
    }

    public function test_working_days_in_a_month(): void
    {
        $this->withHolidays(['2026-12-25' => 'Christmas']);

        $this->assertSame(22, $this->calculator->workingDaysInMonth(2026, 12)); // 23 weekdays - Christmas
    }

    public function test_the_weekend_comes_from_config(): void
    {
        config(['company.weekend_days' => [7]]); // Sunday only: 6-day week
        $this->withHolidays();

        $this->assertSame(6, $this->days('2026-12-14', '2026-12-20'));
    }

    public function test_end_before_start_is_rejected(): void
    {
        $this->withHolidays();
        $this->expectException(InvalidArgumentException::class);

        $this->days('2026-12-18', '2026-12-17');
    }

    public function test_a_range_longer_than_a_year_is_rejected(): void
    {
        $this->withHolidays();
        $this->expectException(InvalidArgumentException::class);

        $this->days('2026-01-01', '2027-01-02');
    }
}
