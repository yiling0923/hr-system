<?php

return [
    // Account picker on the login page. Turn off (HR_DEMO=false) before real use.
    'demo' => (bool) env('HR_DEMO', false),

    // Sidebar. Items marked 'built' => false stay hidden until that part of the system exists.
    'nav' => [
        ['group' => 'Overview', 'items' => [
            ['route' => 'dashboard', 'label' => 'Dashboard', 'icon' => 'home', 'built' => true],
        ]],
        ['group' => 'Admin', 'items' => [
            ['route' => 'audit', 'label' => 'Audit History', 'icon' => 'shield', 'built' => true],
        ]],
    ],
];
