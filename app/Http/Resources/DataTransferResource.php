<?php

namespace App\Http\Resources;

use App\Enums\DataTransferStatus;
use App\Enums\DataTransferType;
use App\Models\DataTransfer;
use Illuminate\Http\Request;

/**
 * @mixin DataTransfer
 */
class DataTransferResource extends BaseResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $downloadable = $this->type === DataTransferType::Export && $this->status === DataTransferStatus::Completed;

        return [
            'id' => $this->id,
            'type' => $this->type->value,
            'status' => $this->status->value,
            'original_name' => $this->original_name,
            'filters' => $this->filters,
            'total_rows' => $this->total_rows,
            'processed_rows' => $this->processed_rows,
            'failed_rows' => $this->failed_rows,
            /** Row errors of an import, e.g. [{"row": 3, "errors": {"email": ["..."]}}]. Not included in lists. */
            'errors' => $this->when(! $request->routeIs('v1.data-transfers.index'), fn () => $this->errors ?? []),
            'download_url' => $downloadable ? route('v1.data-transfers.download', $this->id) : null,
            'requested_by' => $this->whenLoaded('user', fn () => [
                'id' => $this->user->id,
                'name' => $this->user->name,
            ]),
            'completed_at' => $this->completed_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
