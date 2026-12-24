<?php

namespace App\Repositories\Eloquent;

use App\Models\DataTransfer;
use App\Repositories\Contracts\DataTransferRepositoryInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;

class EloquentDataTransferRepository implements DataTransferRepositoryInterface
{
    public function paginate(?int $userId, array $filters, int $perPage): LengthAwarePaginator
    {
        return DataTransfer::query()
            ->with('user')
            ->when($userId, fn (Builder $q, int $id) => $q->where('user_id', $id))
            ->when($filters['type'] ?? null, fn (Builder $q, string $type) => $q->where('type', $type))
            ->when($filters['status'] ?? null, fn (Builder $q, string $status) => $q->where('status', $status))
            ->latest('id')
            ->paginate($perPage)
            ->withQueryString();
    }

    public function create(array $data): DataTransfer
    {
        return DataTransfer::create($data);
    }

    public function update(DataTransfer $transfer, array $data): DataTransfer
    {
        $transfer->update($data);

        return $transfer;
    }
}
