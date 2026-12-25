<?php

namespace App\Http\Resources;

use App\Models\LeaveType;
use Illuminate\Http\Request;

/**
 * One leave type's balance for a year, built from LeaveBalanceService::summary().
 *
 * @property-read array{leave_type: LeaveType, year: int, allocated: int, used: int, pending: int, remaining: int, available: int} $resource
 */
class LeaveBalanceResource extends BaseResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $leaveType = $this->resource['leave_type'];

        return [
            'leave_type' => [
                'id' => $leaveType->id,
                'name' => $leaveType->name,
                'code' => $leaveType->code,
                'is_paid' => $leaveType->is_paid,
            ],
            'year' => (int) $this->resource['year'],
            /** Days given for the year. */
            'allocated' => (int) $this->resource['allocated'],
            /** Days of approved leave. */
            'used' => (int) $this->resource['used'],
            /** Days in requests still waiting for approval. */
            'pending' => (int) $this->resource['pending'],
            /** allocated - used. */
            'remaining' => (int) $this->resource['remaining'],
            /** What can still be requested: remaining - pending (always 0 for unpaid leave, which needs no balance). */
            'available' => (int) $this->resource['available'],
        ];
    }
}
