<?php

namespace App\Repositories\Eloquent;

use App\Models\Attendance;
use App\Repositories\Contracts\AttendanceRepositoryInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;

class EloquentAttendanceRepository implements AttendanceRepositoryInterface
{
    public const RELATIONS = ['employee.user', 'corrector'];

    public function paginate(array $filters, int $perPage): LengthAwarePaginator
    {
        return Attendance::query()
            ->with(self::RELATIONS)
            ->when($filters['team_of'] ?? null, fn (Builder $q, int $id) => $q->whereHas(
                'employee',
                fn (Builder $e) => $e->where('id', $id)->orWhere('manager_id', $id),
            ))
            ->when($filters['employee_id'] ?? null, fn (Builder $q, $id) => $q->where('employee_id', $id))
            ->when($filters['status'] ?? null, fn (Builder $q, $status) => $q->where('status', $status))
            ->when($filters['from'] ?? null, fn (Builder $q, $from) => $q->where('date', '>=', $from))
            ->when($filters['to'] ?? null, fn (Builder $q, $to) => $q->where('date', '<=', $to))
            ->orderByDesc('date')
            ->orderBy('employee_id')
            ->paginate($perPage)
            ->withQueryString();
    }

    public function findForDay(int $employeeId, string $date, bool $lock = false): ?Attendance
    {
        return Attendance::query()
            ->where('employee_id', $employeeId)
            ->where('date', $date)
            ->when($lock, fn (Builder $q) => $q->lockForUpdate())
            ->first();
    }

    public function create(array $data): Attendance
    {
        return Attendance::create($data);
    }

    public function update(Attendance $attendance, array $data): Attendance
    {
        $attendance->update($data);

        return $attendance;
    }

    public function employeesWithoutRecord(array $employeeIds, string $date): array
    {
        $recorded = Attendance::query()
            ->whereIn('employee_id', $employeeIds)
            ->where('date', $date)
            ->pluck('employee_id')
            ->all();

        return array_values(array_diff($employeeIds, $recorded));
    }

    public function summaryBetween(int $employeeId, string $startDate, string $endDate): array
    {
        $rows = Attendance::query()
            ->where('employee_id', $employeeId)
            ->whereBetween('date', [$startDate, $endDate])
            ->get(['status', 'worked_minutes']);

        return [
            'counts' => $rows->countBy(fn (Attendance $a) => $a->status->value)->all(),
            'worked_minutes' => (int) $rows->sum('worked_minutes'),
            'days_recorded' => $rows->count(),
        ];
    }
}
