<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Holiday\IndexHolidayRequest;
use App\Http\Requests\Holiday\StoreHolidayRequest;
use App\Http\Requests\Holiday\UpdateHolidayRequest;
use App\Http\Requests\Holiday\WorkingDaysRequest;
use App\Http\Resources\BaseResourceCollection;
use App\Http\Resources\HolidayResource;
use App\Models\Holiday;
use App\Services\HolidayService;
use App\Services\WorkingDayCalculator;
use Carbon\CarbonImmutable;
use Dedoc\Scramble\Attributes\Group;
use Illuminate\Http\JsonResponse;

#[Group('Holidays', weight: 5)]
class HolidayController extends Controller
{
    public function __construct(
        private readonly HolidayService $holidayService,
        private readonly WorkingDayCalculator $calculator,
    ) {}

    /**
     * List holidays
     *
     * The holidays of one year in date order (default: the current year), optionally one month.
     */
    public function index(IndexHolidayRequest $request): BaseResourceCollection
    {
        return HolidayResource::collection($this->holidayService->list($request->validated()))
            ->withMessage('Holidays retrieved successfully.');
    }

    /**
     * Count working days
     *
     * Working days between two dates, both included: weekends (Saturday and Sunday)
     * and company holidays are skipped. Lets the web app show how many leave days a
     * request will use before it is sent.
     *
     * @response array{success: true, message: string, data: array{start_date: string, end_date: string, working_days: int, calendar_days: int, weekend_days: list<string>, holidays: array<string, string>}}
     */
    public function workingDays(WorkingDaysRequest $request): JsonResponse
    {
        $start = CarbonImmutable::parse($request->validated('start_date'));
        $end = CarbonImmutable::parse($request->validated('end_date'));

        return response()->json([
            'success' => true,
            'message' => 'Working days counted successfully.',
            'data' => [
                'start_date' => $start->format('Y-m-d'),
                'end_date' => $end->format('Y-m-d'),
                ...$this->calculator->breakdown($start, $end),
            ],
        ]);
    }

    /**
     * Create a holiday
     *
     * One holiday per date (422 when the date is taken).
     */
    public function store(StoreHolidayRequest $request): JsonResponse
    {
        return (new HolidayResource($this->holidayService->create($request->validated())))
            ->withMessage('Holiday created successfully.')
            ->response()
            ->setStatusCode(201);
    }

    /**
     * Show a holiday
     */
    public function show(Holiday $holiday): HolidayResource
    {
        return (new HolidayResource($holiday))->withMessage('Holiday retrieved successfully.');
    }

    /**
     * Update a holiday
     *
     * Partial update: send only the fields to change.
     */
    public function update(UpdateHolidayRequest $request, Holiday $holiday): HolidayResource
    {
        return (new HolidayResource($this->holidayService->update($holiday, $request->validated())))
            ->withMessage('Holiday updated successfully.');
    }

    /**
     * Delete a holiday
     */
    public function destroy(Holiday $holiday): JsonResponse
    {
        $this->holidayService->delete($holiday);

        return response()->json([
            'success' => true,
            'message' => 'Holiday deleted successfully.',
        ]);
    }
}
