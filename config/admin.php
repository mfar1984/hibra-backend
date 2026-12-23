<?php

// The admin: where it lives, its menu, and the areas a role can be given.
return [
    // The admin is not at /admin. Set ADMIN_PATH in .env; without it the
    // address is made from the app key, so every install has its own.
    'path' => env('ADMIN_PATH') ?: 'hq-'.substr(hash('sha256', 'hibra-admin|'.env('APP_KEY', '')), 0, 12),

    // After this many wrong sign-ins in a minute, the address and e-mail wait.
    // Shown at the foot of the sidebar.
    'version' => '1.0',

    'sign_in_attempts' => 5,

    // Sidebar: groups fold; a page shows only to roles that may view its area.
    'menu' => [
        ['title' => 'Overview', 'icon' => 'home', 'route' => 'admin.overview'],
        ['title' => 'Firewalls', 'icon' => 'shield', 'items' => [
            ['title' => 'All firewalls', 'slug' => 'firewalls', 'area' => 'firewalls.all'],
            ['title' => 'Activations', 'slug' => 'licences', 'area' => 'firewalls.activations'],
            ['title' => 'Trials', 'slug' => 'trials', 'area' => 'firewalls.trials'],
            ['title' => 'Public names', 'slug' => 'public-names', 'area' => 'firewalls.names'],
        ]],
        ['title' => 'Plugins', 'icon' => 'plug', 'items' => [
            ['title' => 'Plugins', 'slug' => 'plugins', 'area' => 'plugins.plugins'],
            ['title' => 'Subscriptions', 'slug' => 'subscriptions', 'area' => 'plugins.subscriptions'],
            ['title' => 'Coins', 'slug' => 'coins', 'area' => 'plugins.coins'],
        ]],
        ['title' => 'Customers', 'icon' => 'building', 'items' => [
            ['title' => 'Organisations', 'slug' => 'organisations', 'area' => 'customers.organisations'],
            ['title' => 'Contacts', 'slug' => 'contacts', 'area' => 'customers.contacts'],
        ]],
        ['title' => 'Partners', 'icon' => 'hand', 'items' => [
            ['title' => 'Partners', 'slug' => 'partners', 'area' => 'partners.partners'],
            ['title' => 'Applications', 'slug' => 'applications', 'area' => 'partners.applications'],
            ['title' => 'Levels', 'route' => 'admin.levels', 'area' => 'partners.levels'],
            ['title' => 'Marketing Kit', 'slug' => 'kit', 'area' => 'partners.kit'],
        ]],
        ['title' => 'Releases', 'icon' => 'disc', 'items' => [
            ['title' => 'ISO files', 'slug' => 'releases', 'area' => 'releases.iso'],
            ['title' => 'Downloads', 'slug' => 'downloads', 'area' => 'releases.downloads'],
        ]],
        ['title' => 'Threat Map', 'icon' => 'map', 'items' => [
            ['title' => 'Shared data', 'slug' => 'threats', 'area' => 'threats.shared'],
            ['title' => 'Sources', 'slug' => 'sources', 'area' => 'threats.sources'],
            ['title' => 'Patterns', 'slug' => 'patterns', 'area' => 'threats.patterns'],
        ]],
        ['title' => 'Content', 'icon' => 'notes', 'items' => [
            ['title' => 'Security Advisories', 'slug' => 'advisories', 'area' => 'content.advisories'],
            ['title' => 'Release Notes', 'slug' => 'notes', 'area' => 'content.notes'],
        ]],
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
        'Firewalls' => [
            'firewalls.all' => 'All firewalls',
            'firewalls.activations' => 'Activations',
            'firewalls.trials' => 'Trials',
            'firewalls.names' => 'Public names',
        ],
        'Plugins' => [
            'plugins.plugins' => 'Plugins',
            'plugins.subscriptions' => 'Subscriptions',
            'plugins.coins' => 'Coins',
        ],
        'Customers' => [
            'customers.organisations' => 'Organisations',
            'customers.contacts' => 'Contacts',
        ],
        'Partners' => [
            'partners.partners' => 'Partners',
            'partners.applications' => 'Applications',
            'partners.levels' => 'Levels',
            'partners.kit' => 'Marketing Kit',
        ],
        'Releases' => [
            'releases.iso' => 'ISO files',
            'releases.downloads' => 'Downloads',
        ],
        'Threat Map' => [
            'threats.shared' => 'Shared data',
            'threats.sources' => 'Sources',
            'threats.patterns' => 'Patterns',
        ],
        'Content' => [
            'content.advisories' => 'Security Advisories',
            'content.notes' => 'Release Notes',
        ],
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
