<?php

namespace Tests\Unit\Services;

use App\Enums\LeaveStatus;
use App\Exceptions\BusinessException;
use App\Models\LeaveBalance;
use App\Models\LeaveRequest;
use App\Models\LeaveType;
use App\Models\User;
use App\Repositories\Contracts\LeaveBalanceRepositoryInterface;
use App\Repositories\Contracts\LeaveRequestRepositoryInterface;
use App\Services\LeaveRequestService;
use App\Services\WorkingDayCalculator;
use Illuminate\Validation\ValidationException;
use Mockery;
use Mockery\MockInterface;
use Tests\TestCase;

/**
 * Unit tests of the review rules: repositories are mocked, nothing is saved.
 */
class LeaveRequestServiceTest extends TestCase
{
    /** @var LeaveRequestRepositoryInterface&MockInterface */
    private LeaveRequestRepositoryInterface $requests;

    /** @var LeaveBalanceRepositoryInterface&MockInterface */
    private LeaveBalanceRepositoryInterface $balances;

    private LeaveRequestService $service;

    protected function setUp(): void
    {
        parent::setUp();

        $this->requests = Mockery::mock(LeaveRequestRepositoryInterface::class);
        $this->balances = Mockery::mock(LeaveBalanceRepositoryInterface::class);
        $this->service = new LeaveRequestService($this->requests, $this->balances, Mockery::mock(WorkingDayCalculator::class));
    }

    private function request(LeaveStatus $status, bool $paid = true, int $days = 3): LeaveRequest
    {
        $request = new LeaveRequest(['employee_id' => 7, 'leave_type_id' => 1, 'start_date' => '2026-12-10', 'end_date' => '2026-12-14', 'total_days' => $days, 'reason' => 'x']);
        $request->status = $status;
        $request->setRelation('leaveType', new LeaveType(['name' => 'Casual Leave', 'is_paid' => $paid, 'days_per_year' => 12]));

        return $request;
    }

    private function balance(int $allocated, int $used): LeaveBalance
    {
        return new LeaveBalance(['allocated' => $allocated, 'used' => $used]);
    }

    public function test_only_pending_requests_can_be_reviewed_or_cancelled(): void
    {
        $approved = $this->request(LeaveStatus::Approved);
        $this->requests->shouldReceive('lock')->andReturn($approved);
        $this->requests->shouldNotReceive('setStatus');

        foreach (['reject' => fn () => $this->service->reject($approved, new User, 'no'), 'cancel' => fn () => $this->service->cancel($approved)] as $action => $call) {
            try {
                $call();
                $this->fail("{$action} should have been refused.");
            } catch (BusinessException $e) {
                $this->assertSame(409, $e->status());
                $this->assertStringContainsString('this one is approved', $e->getMessage());
            }
        }
    }

    public function test_paid_leave_is_not_approved_beyond_the_balance(): void
    {
        $request = $this->request(LeaveStatus::Pending, paid: true, days: 3);
        $this->requests->shouldReceive('lock')->andReturn($request);
        $this->balances->shouldReceive('lockFor')->andReturn($this->balance(12, 10));
        $this->balances->shouldNotReceive('addUsed');

        $this->expectException(ValidationException::class);

        $this->service->approve($request, new User, null);
    }
}
