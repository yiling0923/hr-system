<?php

return [
    // Account picker on the login page. Turn off (HR_DEMO=false) before real use.
    'demo' => (bool) env('HR_DEMO', false),


    // Default probation length in months for a new hire (to be confirmed by the owner).
    'probation_months' => 3,
];
