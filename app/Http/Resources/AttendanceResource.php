<?php

namespace App\Http\Resources;

use App\Models\Attendance;
use Illuminate\Http\Request;

/**
 * @mixin Attendance
 */
class AttendanceResource extends BaseResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'employee' => $this->whenLoaded('employee', fn () => [
                'id' => $this->employee->id,
                'employee_code' => $this->employee->employee_code,
                'name' => $this->employee->user?->name,
            ]),
            'date' => $this->date->format('Y-m-d'),
            /** HH:MM in the company timezone. */
            'check_in' => $this->check_in !== null ? substr($this->check_in, 0, 5) : null,
            /** HH:MM in the company timezone. */
            'check_out' => $this->check_out !== null ? substr($this->check_out, 0, 5) : null,
            'worked_minutes' => $this->worked_minutes,
            'status' => $this->status->value,
            /** Reason given when the record was corrected. */
            'note' => $this->note,
            'corrected_by' => $this->whenLoaded('corrector', fn () => $this->corrector ? [
                'id' => $this->corrector->id,
                'name' => $this->corrector->name,
            ] : null),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
