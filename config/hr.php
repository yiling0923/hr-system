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
        // Payroll rates: DEMO VALUES, an accountant must check them against the official EPF, PERKESO and LHDN tables.
        // Percentages are in basis points (1100 = 11.00%).
        'epf_ee_bp' => 1100,                // employee EPF
        'epf_er_bp' => 1300,                // employer EPF up to the limit below
        'epf_er_high_bp' => 1200,           // employer EPF above the limit below
        'epf_high_above_sen' => 500000,     // RM5,000
        'epf_ee_60_bp' => 0,                // age 60 and above
        'epf_er_60_bp' => 400,
        'socso_ee_bp' => 50,
        'socso_er_bp' => 175,
        'socso_er_60_bp' => 125,            // age 60 and above: employer only
        'eis_ee_bp' => 20,
        'eis_er_bp' => 20,
        'wage_ceiling_sen' => 600000,       // SOCSO and EIS are worked out on wages up to RM6,000
        'intern_eis' => 1,                  // 1 = interns pay EIS too, 0 = switched off
    ],
];
