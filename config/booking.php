<?php

return [
    /*
     * The studio's local timezone. Weekly slots ("10:00 AM") are in this zone, so it is
     * used to decide "today" and to refuse times that have already passed.
     * (The app itself stores timestamps in UTC; this setting does not change that.)
     */
    'timezone' => env('BOOKING_TIMEZONE', 'Asia/Kolkata'),
];
