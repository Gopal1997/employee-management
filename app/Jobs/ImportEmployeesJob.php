<?php

namespace App\Jobs;

use App\Enums\DataTransferStatus;
use App\Enums\RoleType;
use App\Models\DataTransfer;
use App\Repositories\Contracts\DepartmentRepositoryInterface;
use App\Repositories\Contracts\EmployeeRepositoryInterface;
use App\Services\DataTransferService;
use App\Services\EmployeeService;
use App\Support\Csv;
use App\Support\EmployeeRules;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;

/**
 * Imports employees from an uploaded CSV in the background.
 *
 * Every row is validated with the same rules as the API (EmployeeRules) and
 * saved through EmployeeService, so an imported employee is identical to one
 * created by POST /employees (login, code, welcome email). A bad row is recorded
 * with its row number and skipped; it never stops the rest of the file.
 */
class ImportEmployeesJob implements ShouldQueue
{
    use Queueable;

    /** Most data rows read from one file. */
    public const MAX_ROWS = 1000;

    /** Save progress to the database every this many rows. */
    private const PROGRESS_EVERY = 50;

    /** Not retried: rows already imported would be reported again as duplicates. */
    public int $tries = 1;

    public int $timeout = 600;

    public function __construct(public readonly DataTransfer $transfer) {}

    public function handle(
        DataTransferService $transfers,
        EmployeeService $employeeService,
        EmployeeRepositoryInterface $employees,
        DepartmentRepositoryInterface $departments,
    ): void {
        $transfers->markProcessing($this->transfer);

        $handle = fopen(Storage::disk(DataTransferService::DISK)->path((string) $this->transfer->file_path), 'r');

        if ($handle === false) {
            throw new RuntimeException("Import file for transfer {$this->transfer->id} could not be opened.");
        }

        try {
            $result = $this->importFile($handle, $transfers, $employeeService, $employees, $departments);
        } finally {
            fclose($handle); // closed before finish() deletes the file
        }

        [$status, $outcome] = $result;

        $this->finish($transfers, $status, $outcome);
    }

    /**
     * Read and import every data row. Returns the final status and the counts and
     * errors to store; a file without the required columns fails as a whole.
     *
     * @param  resource  $handle
     * @return array{DataTransferStatus, array<string, mixed>}
     */
    private function importFile(
        $handle,
        DataTransferService $transfers,
        EmployeeService $employeeService,
        EmployeeRepositoryInterface $employees,
        DepartmentRepositoryInterface $departments,
    ): array {
        $headers = Csv::normaliseHeaders(fgetcsv($handle, null, ',', '"', '') ?: []);
        $missing = array_values(array_diff(Csv::REQUIRED_IMPORT_HEADERS, $headers));

        if ($missing !== []) {
            return [DataTransferStatus::Failed, [
                'errors' => [['row' => 1, 'errors' => ['file' => [
                    'Missing required column(s): '.implode(', ', $missing).'. Download the template for the expected format.',
                ]]]],
            ]];
        }

        $departmentIds = array_change_key_case($departments->idsByCode(), CASE_UPPER);
        $rowNumber = 1; // spreadsheet numbering: the header is row 1
        $total = $failed = 0;
        $errors = [];

        while (($row = fgetcsv($handle, null, ',', '"', '')) !== false) {
            $rowNumber++;

            if (Csv::isBlankRow($row)) {
                continue;
            }

            if ($total >= self::MAX_ROWS) {
                $errors[] = ['row' => $rowNumber, 'errors' => ['file' => [
                    'The file has more than '.self::MAX_ROWS.' rows. This row and the rest were skipped.',
                ]]];
                break;
            }

            $total++;
            $rowErrors = $this->importRow($this->combine($headers, $row), $employeeService, $employees, $departmentIds);

            if ($rowErrors !== null) {
                $failed++;
                $errors[] = ['row' => $rowNumber, 'errors' => $rowErrors];
            }

            if ($total % self::PROGRESS_EVERY === 0) {
                $transfers->saveProgress($this->transfer, [
                    'total_rows' => $total, 'processed_rows' => $total - $failed, 'failed_rows' => $failed,
                ]);
            }
        }

        return [DataTransferStatus::Completed, [
            'total_rows' => $total,
            'processed_rows' => $total - $failed,
            'failed_rows' => $failed,
            'errors' => $errors,
        ]];
    }

    /**
     * Called by the queue when handle() throws: the transfer must never stay "processing".
     */
    public function failed(?Throwable $exception): void
    {
        $this->finish(app(DataTransferService::class), DataTransferStatus::Failed, [
            'errors' => [['row' => 0, 'errors' => ['file' => ['The import stopped because of an unexpected error.']]]],
        ]);
    }

    /**
     * Validate and save one row. Returns its errors, or null when it was imported.
     *
     * @param  array<string, string>  $row
     * @param  array<string, int>  $departmentIds
     * @return array<string, list<string>>|null
     */
    private function importRow(
        array $row,
        EmployeeService $employeeService,
        EmployeeRepositoryInterface $employees,
        array $departmentIds,
    ): ?array {
        $errors = [];

        $data = [
            'name' => $row['name'] ?? null,
            'email' => isset($row['email']) ? mb_strtolower($row['email']) : null,
            'designation' => $row['designation'] ?? null,
            'phone' => $row['phone'] ?? null,
            'date_of_joining' => $row['date_of_joining'] ?? null,
            'salary' => $row['salary'] ?? null,
            'department_id' => null,
            'manager_id' => null,
            'role' => RoleType::Employee->value, // an import never creates privileged users
        ];

        if ($code = $row['department_code'] ?? null) {
            $data['department_id'] = $departmentIds[strtoupper($code)] ?? null;
            if ($data['department_id'] === null) {
                $errors['department_code'] = ["Unknown department code \"{$code}\"."];
            }
        }

        if ($managerEmail = $row['manager_email'] ?? null) {
            $data['manager_id'] = $employees->findByEmail($managerEmail)?->id;
            if ($data['manager_id'] === null) {
                $errors['manager_email'] = ["No employee found with the email \"{$managerEmail}\"."];
            }
        }

        $rules = Arr::except(EmployeeRules::create(), ['password', 'status']);
        $validator = Validator::make($data, $rules);

        if ($validator->fails() || $errors !== []) {
            return $errors + $this->renameKeys($validator->errors()->toArray());
        }

        try {
            $employeeService->create($validator->validated());
        } catch (ValidationException $e) {
            return $this->renameKeys($e->errors());
        } catch (Throwable $e) {
            report($e);

            return ['row' => ['This row could not be saved.']];
        }

        return null;
    }

    /**
     * Map header names to cell values; missing or empty cells become null.
     *
     * @param  list<string>  $headers
     * @param  list<string|null>  $row
     * @return array<string, string|null>
     */
    private function combine(array $headers, array $row): array
    {
        $combined = [];

        foreach ($headers as $index => $header) {
            $value = isset($row[$index]) ? trim((string) $row[$index]) : '';
            $combined[$header] = $value === '' ? null : $value;
        }

        return $combined;
    }

    /**
     * Report errors with the CSV column names the user knows.
     *
     * @param  array<string, list<string>>  $errors
     * @return array<string, list<string>>
     */
    private function renameKeys(array $errors): array
    {
        $map = ['department_id' => 'department_code', 'manager_id' => 'manager_email'];
        $renamed = [];

        foreach ($errors as $field => $messages) {
            $renamed[$map[$field] ?? $field] = $messages;
        }

        return $renamed;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function finish(DataTransferService $transfers, DataTransferStatus $status, array $data): void
    {
        // The uploaded file holds personal data: delete it once it has been read.
        if ($this->transfer->file_path) {
            Storage::disk(DataTransferService::DISK)->delete($this->transfer->file_path);
        }

        $transfers->finish($this->transfer, $status, [...$data, 'file_path' => null]);
    }
}
