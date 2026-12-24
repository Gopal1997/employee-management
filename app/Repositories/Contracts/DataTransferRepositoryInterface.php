<?php

namespace App\Repositories\Contracts;

use App\Models\DataTransfer;
use Illuminate\Pagination\LengthAwarePaginator;

interface DataTransferRepositoryInterface
{
    /**
     * Newest first. With $userId only that user's transfers, otherwise all.
     *
     * @param  array{type?: string|null, status?: string|null}  $filters
     * @return LengthAwarePaginator<int, DataTransfer>
     */
    public function paginate(?int $userId, array $filters, int $perPage): LengthAwarePaginator;

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data): DataTransfer;

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(DataTransfer $transfer, array $data): DataTransfer;
}
