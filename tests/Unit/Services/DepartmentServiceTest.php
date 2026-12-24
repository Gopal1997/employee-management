<?php

namespace Tests\Unit\Services;

use App\Exceptions\BusinessException;
use App\Models\Department;
use App\Repositories\Contracts\DepartmentRepositoryInterface;
use App\Services\DepartmentService;
use Illuminate\Pagination\LengthAwarePaginator;
use Mockery;
use Mockery\MockInterface;
use Tests\TestCase;

/**
 * Unit tests: the repository is mocked, so no database is used.
 */
class DepartmentServiceTest extends TestCase
{
    /** @var DepartmentRepositoryInterface&MockInterface */
    private DepartmentRepositoryInterface $repository;

    private DepartmentService $service;

    protected function setUp(): void
    {
        parent::setUp();

        $this->repository = Mockery::mock(DepartmentRepositoryInterface::class);
        $this->service = new DepartmentService($this->repository);
    }

    public function test_list_uses_15_per_page_by_default(): void
    {
        $page = new LengthAwarePaginator([], 0, 15);
        $this->repository->shouldReceive('paginate')->once()->with(['search' => 'eng'], 15)->andReturn($page);

        $this->assertSame($page, $this->service->list(['search' => 'eng']));
    }

    public function test_list_passes_the_requested_page_size(): void
    {
        $page = new LengthAwarePaginator([], 0, 50);
        $this->repository->shouldReceive('paginate')->once()->with(['per_page' => 50], 50)->andReturn($page);

        $this->service->list(['per_page' => 50]);
    }

    public function test_create_stores_through_the_repository(): void
    {
        $data = ['name' => 'Engineering', 'code' => 'ENG'];
        $department = new Department($data);
        $this->repository->shouldReceive('create')->once()->with($data)->andReturn($department);

        $this->assertSame($department, $this->service->create($data));
    }

    public function test_update_changes_through_the_repository(): void
    {
        $department = new Department(['name' => 'Engineering', 'code' => 'ENG']);
        $this->repository->shouldReceive('update')->once()->with($department, ['name' => 'R&D'])->andReturn($department);

        $this->service->update($department, ['name' => 'R&D']);
    }

    public function test_delete_removes_an_empty_department_through_the_repository(): void
    {
        $department = new Department;
        $this->repository->shouldReceive('hasEmployees')->once()->with($department)->andReturnFalse();
        $this->repository->shouldReceive('delete')->once()->with($department);

        $this->service->delete($department);
    }

    public function test_delete_refuses_a_department_that_still_has_employees(): void
    {
        $department = new Department;
        $this->repository->shouldReceive('hasEmployees')->once()->with($department)->andReturnTrue();
        $this->repository->shouldNotReceive('delete');

        try {
            $this->service->delete($department);
            $this->fail('Expected a BusinessException.');
        } catch (BusinessException $e) {
            $this->assertSame(409, $e->status());
            $this->assertStringContainsString('still has employees', $e->getMessage());
        }
    }
}
