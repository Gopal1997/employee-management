<?php

namespace Tests\Feature\DataTransfer;

use App\Enums\DataTransferStatus;
use App\Enums\DataTransferType;
use App\Enums\EmployeeStatus;
use App\Enums\RoleType;
use App\Jobs\ExportEmployeesJob;
use App\Jobs\ImportEmployeesJob;
use App\Mail\DataTransferResultMail;
use App\Mail\WelcomeEmployeeMail;
use App\Models\DataTransfer;
use App\Models\Department;
use App\Models\Employee;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Tests\TestCase;

/**
 * Runs the import and export jobs directly (synchronously) against a fake disk.
 */
class ImportExportJobsTest extends TestCase
{
    use RefreshDatabase;

    private User $hr;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        Mail::fake();

        $this->hr = User::factory()->hr()->create();
    }

    private function importTransfer(string $csv): DataTransfer
    {
        Storage::disk('local')->put('imports/test.csv', $csv);

        return DataTransfer::factory()->create([
            'user_id' => $this->hr->id,
            'type' => DataTransferType::Import,
            'file_path' => 'imports/test.csv',
            'original_name' => 'test.csv',
        ]);
    }

    // ---- Import --------------------------------------------------------

    public function test_the_sample_file_imports_valid_rows_and_reports_bad_ones(): void
    {
        foreach (['ENG' => 'Engineering', 'FIN' => 'Finance', 'SAL' => 'Sales'] as $code => $name) {
            Department::factory()->create(['code' => $code, 'name' => $name]);
        }
        $manager = Employee::factory()->withRole(RoleType::Manager)->create();
        $manager->user->update(['email' => 'manager@example.com']);

        $transfer = $this->importTransfer(file_get_contents(database_path('samples/employees-import-sample.csv')));

        ImportEmployeesJob::dispatchSync($transfer);

        $transfer->refresh();
        $this->assertSame(DataTransferStatus::Completed, $transfer->status);
        $this->assertSame([6, 4, 2], [$transfer->total_rows, $transfer->processed_rows, $transfer->failed_rows]);
        $this->assertNotNull($transfer->completed_at);

        // Bad rows are reported with their spreadsheet row number and CSV column names.
        $this->assertSame(6, $transfer->errors[0]['row']);
        $this->assertArrayHasKey('date_of_joining', $transfer->errors[0]['errors']);
        $this->assertSame(7, $transfer->errors[1]['row']);
        $this->assertArrayHasKey('department_code', $transfer->errors[1]['errors']);
        $this->assertArrayHasKey('salary', $transfer->errors[1]['errors']);

        // Imported rows are full employees: Employee role, code, department and manager.
        $riya = User::where('email', 'riya.shah@example.com')->firstOrFail();
        $this->assertTrue($riya->hasRole(RoleType::Employee));
        $this->assertSame($manager->id, $riya->employee->manager_id);
        $this->assertSame('ENG', $riya->employee->department->code);
        $this->assertMatchesRegularExpression('/^EMP-\d{4,}$/', $riya->employee->employee_code);

        Mail::assertSent(WelcomeEmployeeMail::class, 4);
        Mail::assertSent(DataTransferResultMail::class, fn ($mail) => $mail->hasTo($this->hr->email));

        // The uploaded file (personal data) is deleted after reading.
        Storage::disk('local')->assertMissing('imports/test.csv');
        $this->assertNull($transfer->file_path);
    }

    public function test_a_file_without_the_required_columns_fails(): void
    {
        $transfer = $this->importTransfer("full_name,mail\nAsha,asha@example.com\n");

        ImportEmployeesJob::dispatchSync($transfer);

        $transfer->refresh();
        $this->assertSame(DataTransferStatus::Failed, $transfer->status);
        $this->assertStringContainsString('Missing required column(s): name, email', $transfer->errors[0]['errors']['file'][0]);
        $this->assertSame(0, Employee::count());
        Mail::assertSent(DataTransferResultMail::class);
    }

    public function test_duplicate_emails_and_blank_lines_are_handled(): void
    {
        $existing = User::factory()->create(['email' => 'taken@example.com']);

        $transfer = $this->importTransfer(implode("\n", [
            "\xEF\xBB\xBFName,Email,Designation,Date_of_joining,Salary", // Excel BOM and mixed-case headers
            'Asha,asha@example.com,QA,2026-01-05,50000',
            '',
            'Asha Again,ASHA@example.com,QA,2026-01-05,50000',
            'Taken,taken@example.com,QA,2026-01-05,50000',
            '',
        ]));

        ImportEmployeesJob::dispatchSync($transfer);

        $transfer->refresh();
        $this->assertSame([3, 1, 2], [$transfer->total_rows, $transfer->processed_rows, $transfer->failed_rows]);
        $this->assertSame([4, 5], array_column($transfer->errors, 'row'));
        $this->assertArrayHasKey('email', $transfer->errors[0]['errors']);
        $this->assertNull($existing->refresh()->employee);
    }

    public function test_an_unknown_manager_email_is_a_row_error(): void
    {
        $plain = Employee::factory()->create();

        $transfer = $this->importTransfer(implode("\n", [
            'name,email,designation,date_of_joining,salary,manager_email',
            'A,a@example.com,QA,2026-01-05,50000,nobody@example.com',
            "B,b@example.com,QA,2026-01-05,50000,{$plain->user->email}", // not a Manager
        ]));

        ImportEmployeesJob::dispatchSync($transfer);

        $errors = $transfer->refresh()->errors;
        $this->assertSame(2, $transfer->failed_rows);
        $this->assertArrayHasKey('manager_email', $errors[0]['errors']);
        $this->assertArrayHasKey('manager_email', $errors[1]['errors']);
    }

    public function test_the_failed_hook_never_leaves_a_transfer_processing(): void
    {
        $transfer = $this->importTransfer('name');
        $transfer->update(['status' => DataTransferStatus::Processing]);

        (new ImportEmployeesJob($transfer))->failed(new RuntimeException('boom'));

        $this->assertSame(DataTransferStatus::Failed, $transfer->refresh()->status);
        $this->assertNotNull($transfer->completed_at);
    }

    // ---- Export --------------------------------------------------------

    public function test_export_writes_matching_employees_to_a_private_csv(): void
    {
        $engineering = Department::factory()->create(['code' => 'ENG']);
        $manager = Employee::factory()->withRole(RoleType::Manager)->inDepartment($engineering)->create();
        Employee::factory()->inDepartment($engineering)->managedBy($manager)->create(['designation' => '=HYPERLINK("http://evil")']);
        Employee::factory()->inDepartment($engineering)->create(['status' => EmployeeStatus::Terminated]);
        Employee::factory()->create(); // another department

        $transfer = DataTransfer::factory()->create([
            'user_id' => $this->hr->id,
            'filters' => ['department_id' => $engineering->id, 'status' => 'active'],
        ]);

        ExportEmployeesJob::dispatchSync($transfer);

        $transfer->refresh();
        $this->assertSame(DataTransferStatus::Completed, $transfer->status);
        $this->assertSame(2, $transfer->total_rows);
        Storage::disk('local')->assertExists($transfer->file_path);
        $this->assertStringStartsWith('exports/', $transfer->file_path);

        $lines = array_values(array_filter(explode("\n", Storage::disk('local')->get($transfer->file_path))));
        $this->assertCount(3, $lines); // header + 2 employees
        $this->assertStringStartsWith("\xEF\xBB\xBFemployee_code,name,email,role", $lines[0]);
        $this->assertStringContainsString($manager->user->email, $lines[2]); // manager_email column
        $this->assertStringContainsString("'=HYPERLINK", $lines[2]); // formula neutralised

        Mail::assertSent(DataTransferResultMail::class);
    }
}
