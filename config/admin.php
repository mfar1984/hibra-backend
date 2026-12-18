<?php

// The admin: where it lives, its menu, and the areas a role can be given.
return [
    // The admin is not at /admin. Set ADMIN_PATH in .env; without it the
    // address is made from the app key, so every install has its own.
    'path' => env('ADMIN_PATH') ?: 'hq-'.substr(hash('sha256', 'hibra-admin|'.env('APP_KEY', '')), 0, 12),

    // After this many wrong sign-ins in a minute, the address and e-mail wait.
    'sign_in_attempts' => 5,

    // Sidebar: groups fold; a page shows only to roles that may view its area.
    'menu' => [
        ['title' => 'Overview', 'icon' => 'home', 'route' => 'admin.overview'],
        ['title' => 'System', 'icon' => 'gear', 'items' => [
            ['title' => 'General', 'icon' => 'gear', 'route' => 'admin.general', 'area' => 'system.general'],
            ['title' => 'Integration', 'icon' => 'plug', 'route' => 'admin.integration', 'area' => 'system.integration'],
            ['title' => 'Account Management', 'icon' => 'users', 'route' => 'admin.accounts', 'area' => 'system.accounts'],
            ['title' => 'Roles Management', 'icon' => 'grid', 'route' => 'admin.roles', 'area' => 'system.roles'],
            ['title' => 'Logging', 'icon' => 'log', 'route' => 'admin.logs', 'area' => 'system.logging'],
        ]],
    ],

    // Rows of the roles matrix, grouped as in the sidebar.
    'areas' => [
        'System' => [
            'system.general' => 'General',
            'system.integration' => 'Integration',
            'system.accounts' => 'Account Management',
            'system.roles' => 'Roles Management',
            'system.logging' => 'Logging',
        ],
    ],

    // Account kinds, as the tabs of Account Management show them.
    'kinds' => [
        'administrator' => 'Administrator',
        'staff' => 'Staff',
        'partner' => 'Partner',
        'customer' => 'Customer',
    ],
];
