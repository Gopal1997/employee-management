<?php

namespace App\Services;

use App\Exceptions\BusinessException;
use App\Models\Department;
use App\Repositories\Contracts\DepartmentRepositoryInterface;
use Illuminate\Pagination\LengthAwarePaginator;
use Symfony\Component\HttpFoundation\Response;

class DepartmentService
{
    public const DEFAULT_PER_PAGE = 15;

    public function __construct(
        private readonly DepartmentRepositoryInterface $departments,
    ) {}

    /**
     * @param  array{search?: string|null, sort?: string|null, direction?: string|null, per_page?: int|null}  $filters
     * @return LengthAwarePaginator<int, Department>
     */
    public function list(array $filters): LengthAwarePaginator
    {
        return $this->departments->paginate($filters, (int) ($filters['per_page'] ?? self::DEFAULT_PER_PAGE));
    }

    /**
     * @param  array{name: string, code: string, description?: string|null}  $data
     */
    public function create(array $data): Department
    {
        return $this->departments->create($data);
    }

    /**
     * @param  array{name?: string, code?: string, description?: string|null}  $data
     */
    public function update(Department $department, array $data): Department
    {
        return $this->departments->update($department, $data);
    }

    /**
     * Soft-deletes the department.
     *
     * @throws BusinessException (409) when the department still has employees
     */
    public function delete(Department $department): void
    {
        if ($this->departments->hasEmployees($department)) {
            throw new BusinessException(
                'This department still has employees. Move them to another department first.',
                Response::HTTP_CONFLICT,
            );
        }

        $this->departments->delete($department);
    }
}
