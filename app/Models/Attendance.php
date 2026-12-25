<?php

namespace App\Models;

use App\Enums\AttendanceStatus;
use App\Models\Concerns\StoresPlainDates;
use Database\Factories\AttendanceFactory;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One employee's attendance on one day. date, check_in and check_out are in
 * the company timezone; check_in/check_out are "H:i:s" strings.
 *
 * @property int $id
 * @property int $employee_id
 * @property Carbon $date
 * @property string|null $check_in
 * @property string|null $check_out
 * @property int|null $worked_minutes
 * @property AttendanceStatus $status
 * @property string|null $note
 * @property int|null $corrected_by
 * @property-read Employee $employee
 * @property-read User|null $corrector
 */
class Attendance extends Model
{
    /** @use HasFactory<AttendanceFactory> */
    use HasFactory, StoresPlainDates;

    protected $fillable = [
        'employee_id',
        'date',
        'check_in',
        'check_out',
        'worked_minutes',
        'status',
        'note',
        'corrected_by',
    ];

    protected function casts(): array
    {
        return [
            'date' => 'date',
            'worked_minutes' => 'integer',
            'status' => AttendanceStatus::class,
        ];
    }

    /**
     * @return Attribute<Carbon, string>
     */
    protected function date(): Attribute
    {
        return Attribute::make(set: fn ($value) => self::plainDate($value));
    }

    /**
     * @return BelongsTo<Employee, $this>
     */
    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class)->withTrashed(); // records outlive a deleted employee
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function corrector(): BelongsTo
    {
        return $this->belongsTo(User::class, 'corrected_by');
    }
}
