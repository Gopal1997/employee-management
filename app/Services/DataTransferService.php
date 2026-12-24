<?php

namespace App\Services;

use App\Enums\DataTransferStatus;
use App\Enums\DataTransferType;
use App\Enums\RoleType;
use App\Events\DataTransferFinished;
use App\Exceptions\BusinessException;
use App\Jobs\ExportEmployeesJob;
use App\Jobs\ImportEmployeesJob;
use App\Models\DataTransfer;
use App\Models\User;
use App\Repositories\Contracts\DataTransferRepositoryInterface;
use App\Support\Csv;
use Illuminate\Http\UploadedFile;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Starts employee imports and exports as background jobs and keeps their status.
 * Files live on the private "local" disk (storage/app/private), never in public/.
 */
class DataTransferService
{
    public const DISK = 'local';

    public const DEFAULT_PER_PAGE = 15;

    /** Most row errors stored per import, so one broken file cannot fill the database. */
    public const MAX_STORED_ERRORS = 500;

    public function __construct(
        private readonly DataTransferRepositoryInterface $transfers,
    ) {}

    /**
     * Admin sees every transfer; everyone else only their own.
     *
     * @param  array<string, mixed>  $filters
     * @return LengthAwarePaginator<int, DataTransfer>
     */
    public function list(User $actor, array $filters): LengthAwarePaginator
    {
        $userId = $actor->hasRole(RoleType::Admin) ? null : $actor->id;

        return $this->transfers->paginate($userId, $filters, (int) ($filters['per_page'] ?? self::DEFAULT_PER_PAGE));
    }

    /**
     * Save the upload under a random name and queue the import.
     */
    public function startImport(UploadedFile $file, User $actor): DataTransfer
    {
        $path = $file->store('imports', self::DISK);

        $transfer = $this->transfers->create([
            'user_id' => $actor->id,
            'type' => DataTransferType::Import,
            'status' => DataTransferStatus::Pending,
            'file_path' => $path,
            'original_name' => mb_substr($file->getClientOriginalName(), 0, 255),
        ]);

        ImportEmployeesJob::dispatch($transfer);

        return $transfer;
    }

    /**
     * Queue an export of the employees matching the filters.
     *
     * @param  array{department_id?: int|null, status?: string|null}  $filters
     */
    public function startExport(array $filters, User $actor): DataTransfer
    {
        $transfer = $this->transfers->create([
            'user_id' => $actor->id,
            'type' => DataTransferType::Export,
            'status' => DataTransferStatus::Pending,
            'filters' => array_filter($filters, fn ($value) => $value !== null) ?: null,
        ]);

        ExportEmployeesJob::dispatch($transfer);

        return $transfer;
    }

    public function markProcessing(DataTransfer $transfer): void
    {
        $this->transfers->update($transfer, ['status' => DataTransferStatus::Processing]);
    }

    /**
     * @param  array<string, mixed>  $progress  total_rows, processed_rows, failed_rows
     */
    public function saveProgress(DataTransfer $transfer, array $progress): void
    {
        $this->transfers->update($transfer, $progress);
    }

    /**
     * Mark the transfer finished (completed or failed) and notify the requester.
     *
     * @param  array<string, mixed>  $data
     */
    public function finish(DataTransfer $transfer, DataTransferStatus $status, array $data = []): void
    {
        if (isset($data['errors'])) {
            $data['errors'] = array_slice($data['errors'], 0, self::MAX_STORED_ERRORS) ?: null;
        }

        $this->transfers->update($transfer, [
            ...$data,
            'status' => $status,
            'completed_at' => now(),
        ]);

        DataTransferFinished::dispatch($transfer);
    }

    /**
     * Stream a finished export file to the client.
     *
     * @throws BusinessException 409 while the export is not ready, 410 when the file is gone
     */
    public function download(DataTransfer $transfer): StreamedResponse
    {
        if ($transfer->type !== DataTransferType::Export) {
            throw new BusinessException('Only exports have a file to download.', Response::HTTP_CONFLICT);
        }

        if ($transfer->status !== DataTransferStatus::Completed) {
            throw new BusinessException('The export is not ready yet. Check its status and try again.', Response::HTTP_CONFLICT);
        }

        if (! $transfer->file_path || ! Storage::disk(self::DISK)->exists($transfer->file_path)) {
            throw new BusinessException('The export file is no longer available.', Response::HTTP_GONE);
        }

        return Storage::disk(self::DISK)->download(
            $transfer->file_path,
            "employees-export-{$transfer->id}.csv",
            ['Content-Type' => 'text/csv; charset=UTF-8'],
        );
    }

    /**
     * The empty import template with one example row.
     */
    public function importTemplate(): StreamedResponse
    {
        return response()->streamDownload(function () {
            $out = fopen('php://output', 'w');
            fputcsv($out, Csv::IMPORT_HEADERS, ',', '"', '');
            fputcsv($out, ['Asha Patel', 'asha.patel@example.com', 'ENG', 'QA Engineer', '+91 98765 43210', '2026-01-05', '55000', 'manager@example.com'], ',', '"', '');
            fclose($out);
        }, 'employees-import-template.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
