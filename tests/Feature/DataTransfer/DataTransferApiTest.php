<?php

namespace Tests\Feature\DataTransfer;

use App\Enums\DataTransferStatus;
use App\Enums\DataTransferType;
use App\Enums\RoleType;
use App\Jobs\ExportEmployeesJob;
use App\Jobs\ImportEmployeesJob;
use App\Models\DataTransfer;
use App\Models\Department;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class DataTransferApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Queue::fake();
        Storage::fake('local');
    }

    private function userWithRole(RoleType $role): User
    {
        return User::factory()->withRole($role)->create();
    }

    private function csvUpload(string $name = 'employees.csv'): UploadedFile
    {
        return UploadedFile::fake()->createWithContent(
            $name,
            "name,email,designation,date_of_joining,salary\nAsha,asha@example.com,QA,2026-01-05,50000\n",
        );
    }

    // ---- Template ------------------------------------------------------

    public function test_admin_and_hr_can_download_the_import_template(): void
    {
        foreach ([RoleType::Admin, RoleType::Hr] as $role) {
            $response = $this->actingAs($this->userWithRole($role), 'sanctum')
                ->get('/api/v1/employees/import/template')
                ->assertOk()
                ->assertDownload('employees-import-template.csv');

            $this->assertStringStartsWith(
                'name,email,department_code,designation,phone,date_of_joining,salary,manager_email',
                $response->streamedContent(),
            );
        }
    }

    public function test_manager_and_employee_cannot_use_import_or_export(): void
    {
        foreach ([RoleType::Manager, RoleType::Employee] as $role) {
            $user = $this->userWithRole($role);

            $this->actingAs($user, 'sanctum')->getJson('/api/v1/employees/import/template')->assertForbidden();
            $this->actingAs($user, 'sanctum')->postJson('/api/v1/employees/import', ['file' => $this->csvUpload()])->assertForbidden();
            $this->actingAs($user, 'sanctum')->postJson('/api/v1/employees/export')->assertForbidden();
            $this->actingAs($user, 'sanctum')->getJson('/api/v1/data-transfers')->assertForbidden();
        }

        Queue::assertNothingPushed();
    }

    // ---- Import --------------------------------------------------------

    public function test_hr_starts_an_import_in_the_background(): void
    {
        $hr = $this->userWithRole(RoleType::Hr);

        $response = $this->actingAs($hr, 'sanctum')
            ->postJson('/api/v1/employees/import', ['file' => $this->csvUpload()])
            ->assertAccepted()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.type', 'import')
            ->assertJsonPath('data.status', 'pending')
            ->assertJsonPath('data.original_name', 'employees.csv');

        $transfer = DataTransfer::findOrFail($response->json('data.id'));
        $this->assertSame($hr->id, $transfer->user_id);
        Storage::disk('local')->assertExists($transfer->file_path);
        $this->assertStringStartsWith('imports/', $transfer->file_path);

        Queue::assertPushed(ImportEmployeesJob::class, fn (ImportEmployeesJob $job) => $job->transfer->is($transfer));
    }

    public function test_import_requires_a_csv_file(): void
    {
        $admin = $this->userWithRole(RoleType::Admin);

        $this->actingAs($admin, 'sanctum')->postJson('/api/v1/employees/import')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['file']);

        $this->actingAs($admin, 'sanctum')
            ->postJson('/api/v1/employees/import', ['file' => UploadedFile::fake()->create('photo.pdf', 10, 'application/pdf')])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['file']);

        $this->actingAs($admin, 'sanctum')
            ->postJson('/api/v1/employees/import', ['file' => UploadedFile::fake()->create('big.csv', 3000, 'text/csv')])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['file']);

        Queue::assertNothingPushed();
    }

    // ---- Export --------------------------------------------------------

    public function test_admin_starts_an_export_with_filters(): void
    {
        $department = Department::factory()->create();

        $response = $this->actingAs($this->userWithRole(RoleType::Admin), 'sanctum')
            ->postJson('/api/v1/employees/export', ['department_id' => $department->id, 'status' => 'active'])
            ->assertAccepted()
            ->assertJsonPath('data.type', 'export')
            ->assertJsonPath('data.status', 'pending')
            ->assertJsonPath('data.filters.department_id', $department->id)
            ->assertJsonPath('data.download_url', null);

        Queue::assertPushed(ExportEmployeesJob::class, fn ($job) => $job->transfer->id === $response->json('data.id'));
    }

    public function test_hr_cannot_export_and_filters_are_validated(): void
    {
        $this->actingAs($this->userWithRole(RoleType::Hr), 'sanctum')
            ->postJson('/api/v1/employees/export')
            ->assertForbidden();

        $this->actingAs($this->userWithRole(RoleType::Admin), 'sanctum')
            ->postJson('/api/v1/employees/export', ['department_id' => 999, 'status' => 'retired'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['department_id', 'status']);
    }

    // ---- Status --------------------------------------------------------

    public function test_hr_lists_only_their_own_transfers_and_admin_lists_all(): void
    {
        $hr = $this->userWithRole(RoleType::Hr);
        DataTransfer::factory()->count(2)->create(['user_id' => $hr->id, 'type' => DataTransferType::Import]);
        DataTransfer::factory()->count(3)->create(); // started by other admins

        $this->actingAs($hr, 'sanctum')->getJson('/api/v1/data-transfers')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonMissingPath('data.0.errors');

        $this->actingAs($this->userWithRole(RoleType::Admin), 'sanctum')->getJson('/api/v1/data-transfers')
            ->assertOk()
            ->assertJsonCount(5, 'data');

        $this->actingAs($hr, 'sanctum')->getJson('/api/v1/data-transfers?type=import')
            ->assertOk()
            ->assertJsonCount(2, 'data');
    }

    public function test_only_the_requester_or_an_admin_can_see_a_transfer(): void
    {
        $owner = $this->userWithRole(RoleType::Hr);
        $transfer = DataTransfer::factory()->create([
            'user_id' => $owner->id,
            'type' => DataTransferType::Import,
            'status' => DataTransferStatus::Completed,
            'errors' => [['row' => 3, 'errors' => ['email' => ['The email has already been taken.']]]],
        ]);

        $this->actingAs($owner, 'sanctum')->getJson("/api/v1/data-transfers/{$transfer->id}")
            ->assertOk()
            ->assertJsonPath('data.errors.0.row', 3)
            ->assertJsonPath('data.requested_by.id', $owner->id);

        $this->actingAs($this->userWithRole(RoleType::Admin), 'sanctum')
            ->getJson("/api/v1/data-transfers/{$transfer->id}")
            ->assertOk();

        $this->actingAs($this->userWithRole(RoleType::Hr), 'sanctum')
            ->getJson("/api/v1/data-transfers/{$transfer->id}")
            ->assertForbidden();
    }

    // ---- Download ------------------------------------------------------

    public function test_a_completed_export_can_be_downloaded(): void
    {
        Storage::disk('local')->put('exports/test.csv', "employee_code,name\nEMP-0001,Asha\n");
        $transfer = DataTransfer::factory()->completedExport('exports/test.csv')->create();

        $this->actingAs($transfer->user, 'sanctum')->getJson("/api/v1/data-transfers/{$transfer->id}")
            ->assertJsonPath('data.download_url', route('v1.data-transfers.download', $transfer->id));

        $response = $this->actingAs($transfer->user, 'sanctum')
            ->get("/api/v1/data-transfers/{$transfer->id}/download")
            ->assertOk()
            ->assertDownload("employees-export-{$transfer->id}.csv");

        $this->assertStringContainsString('EMP-0001,Asha', $response->streamedContent());
    }

    public function test_download_is_refused_when_not_ready_or_not_an_export(): void
    {
        $admin = $this->userWithRole(RoleType::Admin);
        $pending = DataTransfer::factory()->create(['user_id' => $admin->id]);
        $import = DataTransfer::factory()->create(['user_id' => $admin->id, 'type' => DataTransferType::Import, 'status' => DataTransferStatus::Completed]);
        $missingFile = DataTransfer::factory()->completedExport('exports/gone.csv')->create(['user_id' => $admin->id]);

        $this->actingAs($admin, 'sanctum')->getJson("/api/v1/data-transfers/{$pending->id}/download")
            ->assertConflict()->assertJsonPath('success', false);
        $this->actingAs($admin, 'sanctum')->getJson("/api/v1/data-transfers/{$import->id}/download")
            ->assertConflict();
        $this->actingAs($admin, 'sanctum')->getJson("/api/v1/data-transfers/{$missingFile->id}/download")
            ->assertGone();
    }

    public function test_another_hr_cannot_download_an_export(): void
    {
        Storage::disk('local')->put('exports/test.csv', 'x');
        $transfer = DataTransfer::factory()->completedExport('exports/test.csv')->create();

        $this->actingAs($this->userWithRole(RoleType::Hr), 'sanctum')
            ->getJson("/api/v1/data-transfers/{$transfer->id}/download")
            ->assertForbidden();
    }
}
