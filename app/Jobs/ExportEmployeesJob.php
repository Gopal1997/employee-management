<?php

namespace App\Jobs;

use App\Enums\DataTransferStatus;
use App\Models\DataTransfer;
use App\Models\Employee;
use App\Repositories\Contracts\EmployeeRepositoryInterface;
use App\Services\DataTransferService;
use App\Support\Csv;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;

/**
 * Writes the employees matching the export filters to a CSV file in private storage,
 * reading them in chunks so a large company does not exhaust memory.
 */
class ExportEmployeesJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $timeout = 600;

    public function __construct(public readonly DataTransfer $transfer) {}

    public function handle(DataTransferService $transfers, EmployeeRepositoryInterface $employees): void
    {
        $transfers->markProcessing($this->transfer);

        $disk = Storage::disk(DataTransferService::DISK);
        $path = "exports/employees-{$this->transfer->id}-".now()->format('Ymd_His').'.csv';
        $disk->makeDirectory('exports');

        $handle = fopen($disk->path($path), 'w');

        if ($handle === false) {
            throw new RuntimeException("Export file for transfer {$this->transfer->id} could not be created.");
        }

        $rows = 0;

        try {
            fwrite($handle, "\xEF\xBB\xBF"); // UTF-8 BOM, so Excel shows names with accents correctly
            fputcsv($handle, Csv::EXPORT_HEADERS, ',', '"', '');

            foreach ($employees->lazyForExport($this->transfer->filters ?? []) as $employee) {
                fputcsv($handle, array_map(Csv::escape(...), $this->toRow($employee)), ',', '"', '');
                $rows++;
            }
        } finally {
            fclose($handle);
        }

        $transfers->finish($this->transfer, DataTransferStatus::Completed, [
            'file_path' => $path,
            'total_rows' => $rows,
            'processed_rows' => $rows,
            'failed_rows' => 0,
        ]);
    }

    /**
     * Called by the queue after the last failed attempt.
     */
    public function failed(?Throwable $exception): void
    {
        app(DataTransferService::class)->finish($this->transfer, DataTransferStatus::Failed, [
            'errors' => [['row' => 0, 'errors' => ['file' => ['The export stopped because of an unexpected error.']]]],
        ]);
    }

    /**
     * @return list<string|null>
     */
    private function toRow(Employee $employee): array
    {
        return [
            $employee->employee_code,
            $employee->user->name,
            $employee->user->email,
            $employee->user->role?->slug->value,
            $employee->department?->code,
            $employee->designation,
            $employee->phone,
            $employee->date_of_joining->format('Y-m-d'),
            $employee->salary,
            $employee->status->value,
            $employee->manager?->user->email,
        ];
    }
}
