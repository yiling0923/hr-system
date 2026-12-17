<?php

return [
    // Account picker on the login page. Turn off (HR_DEMO=false) before real use.
    'demo' => (bool) env('HR_DEMO', false),


    // Default probation length in months for a new hire (to be confirmed by the owner).
    'probation_months' => 3,

    // Yearly leave days for everyone (demo values; the policy may differ by level or length of service).
    'leave' => [
        'entitlement' => ['Annual' => 14, 'Sick' => 14, 'Other' => 3],
        'backdate_sick_days' => 7,      // sick leave may start up to this many days ago
    ],

    // Attendance: arrive any time from "earliest" to "latest", then work "required" minutes.
    'attendance' => [
        'earliest' => '08:00',
        'latest' => '10:00',            // arriving after this is Late
        'required_minutes' => 480,
    ],

    // Values HR can change on the Benefits page (amounts in whole sen). Saved changes are kept in the settings table.
    'settings' => [
        'panel_limit_sen' => 70000,         // panel clinics: RM700 a year, the company pays the clinic
        'dental_limit_sen' => 50000,        // dental and optical: RM500 a year, pay and claim
        'claim_window_days' => 60,          // a claim must be sent within this many days of the receipt
    ],
];
