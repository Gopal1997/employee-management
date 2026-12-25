<?php

namespace Tests\Unit\Support;

use App\Enums\AttendanceStatus;
use App\Support\AttendanceRules;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class AttendanceRulesTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config(['company.office_start' => '09:30', 'company.half_day_hours' => 4]);
    }

    /**
     * @return array<string, array{string, AttendanceStatus}>
     */
    public static function checkIns(): array
    {
        return [
            'early' => ['08:55:00', AttendanceStatus::Present],
            'exactly 09:30' => ['09:30:00', AttendanceStatus::Present],
            'a minute late' => ['09:31:00', AttendanceStatus::Late],
            'afternoon' => ['14:00', AttendanceStatus::Late],
        ];
    }

    #[DataProvider('checkIns')]
    public function test_late_after_the_office_start(string $checkIn, AttendanceStatus $expected): void
    {
        $this->assertSame($expected, AttendanceRules::statusAtCheckIn($checkIn));
    }

    public function test_the_office_start_comes_from_config(): void
    {
        config(['company.office_start' => '10:00']);

        $this->assertSame(AttendanceStatus::Present, AttendanceRules::statusAtCheckIn('09:45:00'));
    }

    public function test_worked_minutes(): void
    {
        $this->assertSame(540, AttendanceRules::workedMinutes('09:00:00', '18:00:00'));
        $this->assertSame(0, AttendanceRules::workedMinutes('09:00', '09:00'));
        $this->assertSame(95, AttendanceRules::workedMinutes('9:05', '10:40:59'));
    }

    public function test_check_out_before_check_in_is_refused(): void
    {
        $this->expectException(InvalidArgumentException::class);

        AttendanceRules::workedMinutes('18:00', '09:00');
    }

    public function test_status_for_a_full_day(): void
    {
        $this->assertSame(AttendanceStatus::Present, AttendanceRules::statusFor('09:00', '18:00'));
        $this->assertSame(AttendanceStatus::Late, AttendanceRules::statusFor('10:00', '18:00'));
        $this->assertSame(AttendanceStatus::HalfDay, AttendanceRules::statusFor('09:00', '12:59'));
        $this->assertSame(AttendanceStatus::Present, AttendanceRules::statusFor('09:00', '13:00'), 'Exactly 4 hours is not a half day.');
        $this->assertSame(AttendanceStatus::HalfDay, AttendanceRules::statusFor('10:00', '12:00'), 'Half day wins over late.');
    }

    public function test_normalise(): void
    {
        $this->assertSame('09:05:00', AttendanceRules::normalise('9:5'));
        $this->assertSame('18:30:15', AttendanceRules::normalise('18:30:15'));
    }
}
