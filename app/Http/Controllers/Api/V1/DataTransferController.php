<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\DataTransfer\IndexDataTransferRequest;
use App\Http\Resources\BaseResourceCollection;
use App\Http\Resources\DataTransferResource;
use App\Models\DataTransfer;
use App\Services\DataTransferService;
use Dedoc\Scramble\Attributes\Group;
use Dedoc\Scramble\Attributes\Response;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\StreamedResponse;

#[Group('Import & Export', weight: 4)]
class DataTransferController extends Controller
{
    public function __construct(
        private readonly DataTransferService $transferService,
    ) {}

    /**
     * List imports and exports
     *
     * Newest first. Admin sees every transfer; HR sees only their own.
     */
    public function index(IndexDataTransferRequest $request): BaseResourceCollection
    {
        $transfers = $this->transferService->list($request->user(), $request->validated());

        return DataTransferResource::collection($transfers)
            ->withMessage('Data transfers retrieved successfully.');
    }

    /**
     * Show an import or export
     *
     * Status, row counts and, for an import, the errors of every rejected row.
     * Only the person who started it, or an Admin.
     */
    public function show(DataTransfer $dataTransfer): DataTransferResource
    {
        Gate::authorize('view', $dataTransfer);

        return (new DataTransferResource($dataTransfer->load('user')))
            ->withMessage('Data transfer retrieved successfully.');
    }

    /**
     * Download an export file
     *
     * The CSV of a completed export. 409 while it is still pending or processing,
     * or for an import. Only the person who started it, or an Admin.
     */
    #[Response(200, 'The CSV file', mediaType: 'text/csv', type: 'string')]
    #[Response(409, 'Not ready yet, or not an export', type: 'array{success: false, message: string}')]
    #[Response(410, 'The file is no longer available', type: 'array{success: false, message: string}')]
    public function download(DataTransfer $dataTransfer): StreamedResponse
    {
        Gate::authorize('download', $dataTransfer);

        return $this->transferService->download($dataTransfer);
    }
}
