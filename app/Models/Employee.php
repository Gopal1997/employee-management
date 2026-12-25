<?php

namespace App\Models;

use App\Enums\EmployeeStatus;
use App\Models\Concerns\StoresPlainDates;
use Database\Factories\EmployeeFactory;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $user_id
 * @property int|null $department_id
 * @property int|null $manager_id
 * @property string|null $employee_code
 * @property string $designation
 * @property string|null $phone
 * @property Carbon $date_of_joining
 * @property string $salary
 * @property EmployeeStatus $status
 * @property-read User $user
 * @property-read Department|null $department
 * @property-read Employee|null $manager
 */
class Employee extends Model
{
    /** @use HasFactory<EmployeeFactory> */
    use HasFactory, SoftDeletes, StoresPlainDates;

    protected $fillable = [
        'user_id',
        'department_id',
        'manager_id',
        'employee_code',
        'designation',
        'phone',
        'date_of_joining',
        'salary',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'date_of_joining' => 'date',
            'salary' => 'decimal:2',
            'status' => EmployeeStatus::class,
        ];
    }

    /**
     * @return Attribute<Carbon, string>
     */
    protected function dateOfJoining(): Attribute
    {
        return Attribute::make(set: fn ($value) => self::plainDate($value));
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<Department, $this>
     */
    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    /**
     * The employee this person reports to.
     *
     * @return BelongsTo<Employee, $this>
     */
    public function manager(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'manager_id');
    }

    /**
     * The employees who report to this person (their team).
     *
     * @return HasMany<Employee, $this>
     */
    public function subordinates(): HasMany
    {
        return $this->hasMany(Employee::class, 'manager_id');
    }

    /**
     * @return HasMany<LeaveBalance, $this>
     */
    public function leaveBalances(): HasMany
    {
        return $this->hasMany(LeaveBalance::class);
    }

    /**
     * @return HasMany<LeaveRequest, $this>
     */
    public function leaveRequests(): HasMany
    {
        return $this->hasMany(LeaveRequest::class);
    }

    /**
     * @return HasMany<Attendance, $this>
     */
    public function attendances(): HasMany
    {
        return $this->hasMany(Attendance::class);
    }
}
