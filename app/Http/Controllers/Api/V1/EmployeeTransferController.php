<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\DataTransfer\ExportEmployeesRequest;
use App\Http\Requests\DataTransfer\ImportEmployeesRequest;
use App\Http\Resources\DataTransferResource;
use App\Services\DataTransferService;
use Dedoc\Scramble\Attributes\Group;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

#[Group('Import & Export', weight: 4)]
class EmployeeTransferController extends Controller
{
    public function __construct(
        private readonly DataTransferService $transferService,
    ) {}

    /**
     * Download the import template
     *
     * A CSV with the expected columns and one example row. Required columns:
     * name, email, designation, date_of_joining (YYYY-MM-DD) and salary.
     * Optional: department_code, phone and manager_email.
     */
    public function template(): StreamedResponse
    {
        return $this->transferService->importTemplate();
    }

    /**
     * Import employees from CSV
     *
     * Uploads the file and imports it in the background (a queue worker must be running).
     * Returns 202 with a transfer to follow at GET /data-transfers/{id}. Each row is
     * validated like POST /employees; bad rows are skipped and listed with their row
     * number. Imported employees get the employee role and a welcome email.
     * The requester is emailed when it finishes.
     */
    public function import(ImportEmployeesRequest $request): JsonResponse
    {
        $transfer = $this->transferService->startImport($request->file('file'), $request->user());

        return (new DataTransferResource($transfer))
            ->withMessage('Import started. Check its status at the data transfer endpoint.')
            ->response()
            ->setStatusCode(202);
    }

    /**
     * Export employees to CSV
     *
     * Builds the file in the background (a queue worker must be running). Returns 202
     * with a transfer; once its status is completed, download the file from its download_url.
     */
    public function export(ExportEmployeesRequest $request): JsonResponse
    {
        $transfer = $this->transferService->startExport($request->validated(), $request->user());

        return (new DataTransferResource($transfer))
            ->withMessage('Export started. Check its status at the data transfer endpoint.')
            ->response()
            ->setStatusCode(202);
    }
}
