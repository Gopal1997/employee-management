<?php

namespace Database\Factories;

use App\Enums\LeaveStatus;
use App\Models\Employee;
use App\Models\LeaveRequest;
use App\Models\LeaveType;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * A pending one-day request. total_days is set directly (not calculated).
 *
 * @extends Factory<LeaveRequest>
 */
class LeaveRequestFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $start = now()->addWeek()->startOfWeek(); // a Monday

        return [
            'employee_id' => Employee::factory(),
            'leave_type_id' => LeaveType::factory(),
            'start_date' => $start->format('Y-m-d'),
            'end_date' => $start->format('Y-m-d'),
            'total_days' => 1,
            'reason' => fake()->sentence(),
        ];
    }

    public function between(string $start, string $end, int $totalDays): static
    {
        return $this->state(fn (array $attributes) => [
            'start_date' => $start,
            'end_date' => $end,
            'total_days' => $totalDays,
        ]);
    }

    public function withStatus(LeaveStatus $status, ?User $reviewer = null): static
    {
        return $this->afterMaking(function (LeaveRequest $request) use ($status, $reviewer) {
            $request->status = $status;

            if ($status === LeaveStatus::Approved || $status === LeaveStatus::Rejected) {
                $request->reviewed_by = $reviewer?->id;
                $request->reviewed_at = now();
            }
        });
    }
}
