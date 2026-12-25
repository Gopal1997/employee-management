<?php

namespace Database\Seeders;

use App\Models\LeaveType;
use Illuminate\Database\Seeder;

class LeaveTypeSeeder extends Seeder
{
    /**
     * The standard leave types. Creates missing ones only, so later edits made
     * through the API are kept when the seeder runs again.
     */
    public function run(): void
    {
        $types = [
            ['code' => 'CL', 'name' => 'Casual Leave', 'days_per_year' => 12, 'is_paid' => true, 'description' => 'Short personal matters.'],
            ['code' => 'SL', 'name' => 'Sick Leave', 'days_per_year' => 8, 'is_paid' => true, 'description' => 'Illness or medical appointments.'],
            ['code' => 'AL', 'name' => 'Annual Leave', 'days_per_year' => 15, 'is_paid' => true, 'description' => 'Planned holidays.'],
            ['code' => 'UL', 'name' => 'Unpaid Leave', 'days_per_year' => 0, 'is_paid' => false, 'description' => 'Leave without pay; deducted from salary.'],
        ];

        foreach ($types as $type) {
            LeaveType::firstOrCreate(['code' => $type['code']], $type);
        }
    }
}
