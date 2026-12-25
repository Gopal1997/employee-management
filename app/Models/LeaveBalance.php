<?php

namespace App\Models;

use Database\Factories\LeaveBalanceFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $employee_id
 * @property int $leave_type_id
 * @property int $year
 * @property int $allocated
 * @property int $used
 * @property-read Employee $employee
 * @property-read LeaveType $leaveType
 */
class LeaveBalance extends Model
{
    /** @use HasFactory<LeaveBalanceFactory> */
    use HasFactory;

    protected $fillable = [
        'employee_id',
        'leave_type_id',
        'year',
        'allocated',
        'used',
    ];

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'used' => 0,
    ];

    protected function casts(): array
    {
        return [
            'year' => 'integer',
            'allocated' => 'integer',
            'used' => 'integer',
        ];
    }

    public function remaining(): int
    {
        return max(0, $this->allocated - $this->used);
    }

    /**
     * @return BelongsTo<Employee, $this>
     */
    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class)->withTrashed(); // records outlive a deleted employee
    }

    /**
     * @return BelongsTo<LeaveType, $this>
     */
    public function leaveType(): BelongsTo
    {
        return $this->belongsTo(LeaveType::class);
    }
}
