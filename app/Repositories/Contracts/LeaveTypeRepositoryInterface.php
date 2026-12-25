<?php

namespace App\Repositories\Contracts;

use App\Models\LeaveType;
use Illuminate\Pagination\LengthAwarePaginator;

interface LeaveTypeRepositoryInterface
{
    /**
     * @param  array{search?: string|null, is_paid?: bool|null}  $filters
     * @return LengthAwarePaginator<int, LeaveType>
     */
    public function paginate(array $filters, int $perPage): LengthAwarePaginator;

    /**
     * @param  array{name: string, code: string, days_per_year: int, is_paid?: bool, description?: string|null}  $data
     */
    public function create(array $data): LeaveType;

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(LeaveType $leaveType, array $data): LeaveType;

    public function delete(LeaveType $leaveType): void;
}
