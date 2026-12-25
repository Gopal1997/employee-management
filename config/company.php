<?php

/*
|--------------------------------------------------------------------------
| Company working time
|--------------------------------------------------------------------------
| Used to count working days (leave, attendance summary) and to judge attendance.
| Decided with the client on 24 Dec 2026: Monday to Friday, late after 09:30.
*/

return [

    /*
     * Weekly days off, as ISO day numbers (1 = Monday ... 7 = Sunday).
     * Default: Saturday and Sunday.
     */
    'weekend_days' => array_map('intval', explode(',', env('COMPANY_WEEKEND_DAYS', '6,7'))),

    /*
     * Office start time (HH:MM, company timezone). A check-in after it counts as late.
     */
    'office_start' => env('COMPANY_OFFICE_START', '09:30'),

    /*
     * Fewer worked hours than this in a day counts as a half day.
     */
    'half_day_hours' => (float) env('COMPANY_HALF_DAY_HOURS', 4),

    /*
     * Timezone of the office. Attendance dates and times are taken in this zone,
     * while the database timestamps stay in the app timezone (UTC).
     */
    'timezone' => env('COMPANY_TIMEZONE', 'Asia/Kolkata'),

];
