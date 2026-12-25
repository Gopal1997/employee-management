<?php

namespace Database\Seeders;

use App\Models\Holiday;
use Illuminate\Database\Seeder;

class HolidaySeeder extends Seeder
{
    /**
     * Fixed-date public holidays for the current and next year (demo data;
     * festivals with moving dates are added by HR through the API).
     * Never runs in production.
     */
    public function run(): void
    {
        if (app()->isProduction()) {
            return;
        }

        $holidays = [
            '01-01' => 'New Year\'s Day',
            '01-26' => 'Republic Day',
            '05-01' => 'Labour Day',
            '08-15' => 'Independence Day',
            '10-02' => 'Gandhi Jayanti',
            '12-25' => 'Christmas',
        ];

        foreach ([now()->year, now()->year + 1] as $year) {
            foreach ($holidays as $monthDay => $name) {
                Holiday::firstOrCreate(['date' => "{$year}-{$monthDay}"], ['name' => $name]);
            }
        }
    }
}
