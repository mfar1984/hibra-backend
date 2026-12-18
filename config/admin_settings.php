<?php

// The fields of the General and Integration pages, tab by tab. Each field is
// saved as a setting under its key; 'default' is shown until one is saved.
$site = require __DIR__.'/site.php';
$m = $site['manufacturer'];
$d = $site['developer'];

return [
    'general' => [
        'site' => ['title' => 'Site', 'fields' => [
            'site.name' => ['label' => 'Site name', 'help' => 'Shown in titles and e-mails', 'default' => 'HibraOS'],
            'site.url' => ['label' => 'Public website', 'help' => 'The address of the public site', 'type' => 'url', 'default' => 'https://www.hibra.org'],
            'site.portal_url' => ['label' => 'Portal address', 'help' => 'Where partners and customers sign in', 'type' => 'url', 'default' => 'https://portal.hibra.org'],
            'site.api_url' => ['label' => 'API address', 'help' => 'What firewalls call', 'type' => 'url', 'default' => 'https://api.hibra.org'],
            'site.timezone' => ['label' => 'Time zone', 'help' => 'Times in the admin and its logs', 'type' => 'timezone', 'default' => 'Asia/Kuala_Lumpur'],
            'site.support_email' => ['label' => 'Support e-mail', 'help' => 'Where customer questions go', 'type' => 'email', 'default' => $m['email']],
        ]],
        'company' => ['title' => 'Company', 'fields' => [
            'manufacturer.name' => ['label' => 'Manufacturer', 'default' => $m['name']],
            'manufacturer.registration' => ['label' => 'Registration number', 'default' => $m['registration']],
            'manufacturer.address' => ['label' => 'Address', 'help' => 'One line per row', 'type' => 'textarea', 'default' => implode("\n", $m['address'])],
            'manufacturer.phone' => ['label' => 'Phone', 'default' => $m['phone']],
            'manufacturer.whatsapp' => ['label' => 'WhatsApp', 'default' => $m['whatsapp']],
            'manufacturer.email' => ['label' => 'E-mail', 'type' => 'email', 'default' => $m['email']],
            'developer.name' => ['label' => 'Developer', 'default' => $d['name']],
            'developer.address' => ['label' => 'Developer address', 'help' => 'One line per row', 'type' => 'textarea', 'default' => implode("\n", $d['address'])],
            'developer.email' => ['label' => 'Developer e-mail', 'type' => 'email', 'default' => $d['email']],
        ]],
        'branding' => ['title' => 'Branding', 'fields' => [
            'brand.product' => ['label' => 'Product name', 'help' => 'As written everywhere', 'default' => 'HibraOS'],
            'brand.tagline' => ['label' => 'Tagline', 'default' => 'Next-Generation Firewall'],
            'brand.share_title' => ['label' => 'Share title', 'help' => 'Shown when a link is shared', 'default' => 'HibraOS: Next-Generation Firewall'],
            'brand.share_description' => ['label' => 'Share description', 'type' => 'textarea', 'default' => 'HibraOS is a next-generation firewall that protects, filters and connects your network.'],
            'brand.colour' => ['label' => 'Main colour', 'type' => 'color', 'default' => '#0b2259'],
            'brand.accent' => ['label' => 'Accent colour', 'type' => 'color', 'default' => '#2468f2'],
        ]],
        'security' => ['title' => 'Security', 'fields' => [
            'security.session_minutes' => ['label' => 'Sign out after', 'help' => 'Minutes without activity', 'type' => 'number', 'min' => 5, 'max' => 720, 'default' => '60'],
            'security.attempts' => ['label' => 'Wrong passwords allowed', 'help' => 'Per minute, per address and e-mail', 'type' => 'number', 'min' => 3, 'max' => 20, 'default' => '5'],
            'security.admin_ips' => ['label' => 'Admin only from', 'help' => 'Addresses or ranges, one per row. Empty: from anywhere', 'type' => 'textarea', 'default' => ''],
        ]],
    ],
    'integration' => [
        'email' => ['title' => 'Email', 'fields' => [
            'mail.host' => ['label' => 'SMTP server', 'help' => 'For example mail.hibra.org', 'default' => ''],
            'mail.port' => ['label' => 'Port', 'type' => 'number', 'min' => 1, 'max' => 65535, 'default' => '587'],
            'mail.encryption' => ['label' => 'Encryption', 'type' => 'select', 'options' => ['tls' => 'STARTTLS (587)', 'ssl' => 'SSL/TLS (465)'], 'default' => 'tls'],
            'mail.username' => ['label' => 'User name', 'default' => ''],
            'mail.password' => ['label' => 'Password', 'type' => 'secret', 'default' => ''],
            'mail.from_address' => ['label' => 'Send as', 'type' => 'email', 'default' => 'no-reply@hibra.org'],
            'mail.from_name' => ['label' => 'Sender name', 'default' => 'HibraOS'],
        ]],
        'cloudflare' => ['title' => 'Cloudflare', 'fields' => [
            'cloudflare.zone' => ['label' => 'Zone ID', 'help' => 'Of the domain that holds firewall names', 'default' => ''],
            'cloudflare.domain' => ['label' => 'Firewall domain', 'help' => 'Firewalls get {id}.fw. under it', 'default' => 'hibraos.com'],
            'cloudflare.token' => ['label' => 'API token', 'help' => 'A token limited to DNS edit on that zone', 'type' => 'secret', 'default' => ''],
        ]],
        'keys' => ['title' => 'API Keys', 'fields' => []],
    ],
];
