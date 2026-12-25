<?php

namespace App\Services;

use App\Exceptions\BusinessException;
use App\Models\LeaveType;
use App\Repositories\Contracts\LeaveRequestRepositoryInterface;
use App\Repositories\Contracts\LeaveTypeRepositoryInterface;
use Illuminate\Pagination\LengthAwarePaginator;
use Symfony\Component\HttpFoundation\Response;

class LeaveTypeService
{
    public const DEFAULT_PER_PAGE = 15;

    public function __construct(
        private readonly LeaveTypeRepositoryInterface $leaveTypes,
        private readonly LeaveRequestRepositoryInterface $leaveRequests,
    ) {}

    /**
     * @param  array{search?: string|null, is_paid?: bool|null, per_page?: int|null}  $filters
     * @return LengthAwarePaginator<int, LeaveType>
     */
    public function list(array $filters): LengthAwarePaginator
    {
        return $this->leaveTypes->paginate($filters, (int) ($filters['per_page'] ?? self::DEFAULT_PER_PAGE));
    }

    /**
     * An unpaid leave type has no yearly quota, so its days_per_year is always 0.
     *
     * @param  array{name: string, code: string, days_per_year: int, is_paid?: bool, description?: string|null}  $data
     */
    public function create(array $data): LeaveType
    {
        return $this->leaveTypes->create($this->normalise($data));
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(LeaveType $leaveType, array $data): LeaveType
    {
        $isPaid = $data['is_paid'] ?? $leaveType->is_paid;

        return $this->leaveTypes->update($leaveType, $this->normalise([...$data, 'is_paid' => $isPaid]));
    }

    /**
     * Delete a leave type and its balances.
     *
     * @throws BusinessException 409 once anyone has requested leave of this type
     */
    public function delete(LeaveType $leaveType): void
    {
        if ($this->leaveRequests->existsForLeaveType($leaveType->id)) {
            throw new BusinessException(
                'This leave type has been used in leave requests and cannot be deleted.',
                Response::HTTP_CONFLICT,
            );
        }

        $this->leaveTypes->delete($leaveType);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function normalise(array $data): array
    {
        // Validated booleans may arrive as 0/1 or "0"/"1", not only true/false.
        $data['is_paid'] = (bool) ($data['is_paid'] ?? true);

        if (! $data['is_paid']) {
            $data['days_per_year'] = 0;
        }

        return $data;
    }
}
