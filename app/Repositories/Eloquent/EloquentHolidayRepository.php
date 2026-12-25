<?php

namespace App\Repositories\Eloquent;

use App\Models\Holiday;
use App\Repositories\Contracts\HolidayRepositoryInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;

class EloquentHolidayRepository implements HolidayRepositoryInterface
{
    public function paginate(array $filters, int $perPage): LengthAwarePaginator
    {
        return Holiday::query()
            ->whereYear('date', $filters['year'])
            ->when($filters['month'] ?? null, fn (Builder $q, int $month) => $q->whereMonth('date', $month))
            ->when($filters['search'] ?? null, fn (Builder $q, string $search) => $q->where('name', 'like', "%{$search}%"))
            ->orderBy('date')
            ->paginate($perPage)
            ->withQueryString();
    }

    public function create(array $data): Holiday
    {
        return Holiday::create($data);
    }

    public function update(Holiday $holiday, array $data): Holiday
    {
        $holiday->update($data);

        return $holiday;
    }

    public function delete(Holiday $holiday): void
    {
        $holiday->delete();
    }

    public function namesBetween(string $startDate, string $endDate): array
    {
        return Holiday::query()
            ->whereBetween('date', [$startDate, $endDate])
            ->orderBy('date')
            ->get(['date', 'name'])
            ->mapWithKeys(fn (Holiday $holiday) => [$holiday->date->format('Y-m-d') => $holiday->name])
            ->all();
    }
}
