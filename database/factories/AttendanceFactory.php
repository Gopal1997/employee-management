<?php

namespace Database\Factories;

use App\Enums\AttendanceStatus;
use App\Models\Attendance;
use App\Models\Employee;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * A full, on-time working day.
 *
 * @extends Factory<Attendance>
 */
class AttendanceFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'employee_id' => Employee::factory(),
            'date' => now()->format('Y-m-d'),
            'check_in' => '09:15:00',
            'check_out' => '18:15:00',
            'worked_minutes' => 540,
            'status' => AttendanceStatus::Present,
        ];
    }

    public function on(string $date): static
    {
        return $this->state(fn (array $attributes) => ['date' => $date]);
    }

    /**
     * Checked in, not yet checked out.
     */
    public function open(string $checkIn = '09:15:00'): static
    {
        return $this->state(fn (array $attributes) => [
            'check_in' => $checkIn,
            'check_out' => null,
            'worked_minutes' => null,
        ]);
    }

    public function withStatus(AttendanceStatus $status): static
    {
        return $this->state(fn (array $attributes) => ['status' => $status]);
    }
}
