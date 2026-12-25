<?php

namespace App\Repositories\Contracts;

use App\Models\Holiday;
use Illuminate\Pagination\LengthAwarePaginator;

interface HolidayRepositoryInterface
{
    /**
     * Holidays in date order, filtered by year (and month), with optional search.
     *
     * @param  array{year: int, month?: int|null, search?: string|null}  $filters
     * @return LengthAwarePaginator<int, Holiday>
     */
    public function paginate(array $filters, int $perPage): LengthAwarePaginator;

    /**
     * @param  array{name: string, date: string, description?: string|null}  $data
     */
    public function create(array $data): Holiday;

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(Holiday $holiday, array $data): Holiday;

    public function delete(Holiday $holiday): void;

    /**
     * Holiday dates (Y-m-d) between two dates, both inclusive, keyed by date with the holiday name.
     *
     * @return array<string, string>
     */
    public function namesBetween(string $startDate, string $endDate): array;
}
