<?php

namespace App\Services;

use App\Models\Holiday;
use App\Repositories\Contracts\HolidayRepositoryInterface;
use Illuminate\Pagination\LengthAwarePaginator;

class HolidayService
{
    public const DEFAULT_PER_PAGE = 50;

    public function __construct(
        private readonly HolidayRepositoryInterface $holidays,
    ) {}

    /**
     * Holidays of one year (default: the current year).
     *
     * @param  array{year?: int|null, month?: int|null, search?: string|null, per_page?: int|null}  $filters
     * @return LengthAwarePaginator<int, Holiday>
     */
    public function list(array $filters): LengthAwarePaginator
    {
        $filters['year'] = (int) ($filters['year'] ?? now()->year);

        return $this->holidays->paginate($filters, (int) ($filters['per_page'] ?? self::DEFAULT_PER_PAGE));
    }

    /**
     * @param  array{name: string, date: string, description?: string|null}  $data
     */
    public function create(array $data): Holiday
    {
        return $this->holidays->create($data);
    }

    /**
     * @param  array{name?: string, date?: string, description?: string|null}  $data
     */
    public function update(Holiday $holiday, array $data): Holiday
    {
        return $this->holidays->update($holiday, $data);
    }

    public function delete(Holiday $holiday): void
    {
        $this->holidays->delete($holiday);
    }
}
