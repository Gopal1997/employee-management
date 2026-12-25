<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Api\V1\Concerns\ResolvesTargetEmployee;
use App\Http\Controllers\Controller;
use App\Http\Requests\Attendance\AttendanceSummaryRequest;
use App\Http\Requests\Attendance\IndexAttendanceRequest;
use App\Http\Requests\Attendance\UpdateAttendanceRequest;
use App\Http\Resources\AttendanceResource;
use App\Http\Resources\BaseResourceCollection;
use App\Models\Attendance;
use App\Services\AttendanceService;
use Dedoc\Scramble\Attributes\Group;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

#[Group('Attendance', weight: 8)]
class AttendanceController extends Controller
{
    use ResolvesTargetEmployee;

    public function __construct(
        private readonly AttendanceService $attendanceService,
    ) {}

    /**
     * Check in
     *
     * Records today's check-in at the current time (company timezone). After 09:30
     * the day is marked late. Once a day (409); not on a day of approved leave (409).
     */
    public function checkIn(Request $request): JsonResponse
    {
        return (new AttendanceResource($this->attendanceService->checkIn($request->user())))
            ->withMessage('Checked in successfully.')
            ->response()
            ->setStatusCode(201);
    }

    /**
     * Check out
     *
     * Records today's check-out and the minutes worked. Under 4 hours the day becomes
     * a half day. Needs a check-in first (409); once a day (409).
     */
    public function checkOut(Request $request): AttendanceResource
    {
        return (new AttendanceResource($this->attendanceService->checkOut($request->user())))
            ->withMessage('Checked out successfully.');
    }

    /**
     * List attendance
     *
     * Newest day first. Admin and HR see everyone; anyone else their own and their team's.
     */
    public function index(IndexAttendanceRequest $request): BaseResourceCollection
    {
        return AttendanceResource::collection($this->attendanceService->list($request->user(), $request->validated()))
            ->withMessage('Attendance retrieved successfully.');
    }

    /**
     * Monthly summary
     *
     * Working days in the month and how many were present, late, half day, absent
     * or on leave, plus hours worked. Default: your own, the current month. With
     * employee_id: Admin and HR anyone, a Manager their team (403 otherwise).
     *
     * @response array{success: true, message: string, data: array{employee_id: int, month: string, working_days: int, days_recorded: int, present: int, late: int, half_day: int, absent: int, on_leave: int, worked_minutes: int, worked_hours: float}}
     */
    public function summary(AttendanceSummaryRequest $request): JsonResponse
    {
        $employee = $this->targetEmployee($request->user(), $request->integer('employee_id') ?: null);
        $month = $request->validated('month') ?? AttendanceService::now()->format('Y-m');

        return response()->json([
            'success' => true,
            'message' => 'Attendance summary retrieved successfully.',
            'data' => ['employee_id' => $employee->id, ...$this->attendanceService->summary($employee, $month)],
        ]);
    }

    /**
     * Correct an attendance record
     *
     * For HR (and Admin): fix the times or status, with a note saying why. Without
     * a status it is worked out again from the times. Nobody can correct their own
     * record, and only an Admin can correct an Admin's or HR user's (403).
     */
    public function update(UpdateAttendanceRequest $request, Attendance $attendance): AttendanceResource
    {
        Gate::authorize('update', $attendance);

        $corrected = $this->attendanceService->correct($attendance, $request->validated(), $request->user());

        return (new AttendanceResource($corrected))->withMessage('Attendance corrected successfully.');
    }
}
