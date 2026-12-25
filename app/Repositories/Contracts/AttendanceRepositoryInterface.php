<?php

namespace App\Repositories\Contracts;

use App\Models\Attendance;
use Illuminate\Pagination\LengthAwarePaginator;

interface AttendanceRepositoryInterface
{
    /**
     * Newest day first. "team_of" (set by the service) limits the list to that
     * employee and their direct reports.
     *
     * @param  array{team_of?: int|null, employee_id?: int|null, status?: string|null, from?: string|null, to?: string|null}  $filters
     * @return LengthAwarePaginator<int, Attendance>
     */
    public function paginate(array $filters, int $perPage): LengthAwarePaginator;

    /**
     * The employee's record for the day, optionally locked for the rest of the transaction.
     */
    public function findForDay(int $employeeId, string $date, bool $lock = false): ?Attendance;

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data): Attendance;

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(Attendance $attendance, array $data): Attendance;

    /**
     * Ids of the given employees who have no record on the date.
     *
     * @param  list<int>  $employeeIds
     * @return list<int>
     */
    public function employeesWithoutRecord(array $employeeIds, string $date): array;

    /**
     * Number of records per status in the date range, plus total worked minutes.
     *
     * @return array{counts: array<string, int>, worked_minutes: int, days_recorded: int}
     */
    public function summaryBetween(int $employeeId, string $startDate, string $endDate): array;
}
