<?php

// The fields of the General and Integration pages, tab by tab. Each field is
// saved as a setting under its key; 'default' is shown until one is saved.
$site = require __DIR__.'/site.php';
$m = $site['manufacturer'];
$d = $site['developer'];

return [
    'general' => [
        'general' => ['title' => 'General', 'fields' => [
            '#site' => ['heading' => 'Site', 'help' => 'Names and addresses the portal uses.'],
            'site.name' => ['label' => 'Site name', 'help' => 'Shown in titles and e-mails', 'default' => 'HibraOS'],
            'site.url' => ['label' => 'Public website', 'help' => 'The address of the public site', 'type' => 'url', 'default' => 'https://www.hibra.org'],
            'site.portal_url' => ['label' => 'Portal address', 'help' => 'Where partners and customers sign in', 'type' => 'url', 'default' => 'https://portal.hibra.org'],
            'site.support_email' => ['label' => 'Support e-mail', 'help' => 'Shown in Help; where customer questions go', 'type' => 'email', 'default' => 'support@hibra.org'],
            'site.partner_email' => ['label' => 'Partner e-mail', 'help' => 'Told of each new partner application', 'type' => 'email', 'default' => 'partner@hibra.org'],
            '#region' => ['heading' => 'Region and display', 'help' => 'How times, dates and lists look in the admin.'],
            'site.timezone' => ['label' => 'Time zone', 'help' => 'Times in the admin and its logs', 'type' => 'timezone', 'default' => 'Asia/Kuala_Lumpur'],
            'site.date_format' => ['label' => 'Date format', 'type' => 'select', 'default' => 'j M Y', 'options' => ['j M Y' => '18 Dec 2026', 'd/m/Y' => '18/12/2026', 'Y-m-d' => '2026-12-18', 'm/d/Y' => '12/18/2026']],
            'site.time_format' => ['label' => 'Time format', 'type' => 'select', 'default' => 'H:i', 'options' => ['H:i' => '24-hour (21:05)', 'g:i A' => '12-hour (9:05 PM)']],
            'site.per_page' => ['label' => 'Rows per page', 'help' => 'In every list', 'type' => 'select', 'default' => '25', 'options' => ['25' => '25', '50' => '50', '100' => '100']],
            'site.country' => ['label' => 'Default country', 'help' => 'Filled in on new customers and partners', 'type' => 'select', 'options' => array_combine(require __DIR__.'/countries.php', require __DIR__.'/countries.php'), 'default' => 'Malaysia'],
            '#company' => ['heading' => 'Manufacturer', 'help' => 'The company that sells HibraOS, as printed on licences and the website.'],
            'manufacturer.name' => ['label' => 'Company name', 'default' => $m['name']],
            'manufacturer.registration' => ['label' => 'Registration number', 'default' => $m['registration']],
            'manufacturer.address' => ['label' => 'Address', 'help' => 'One line per row', 'type' => 'textarea', 'default' => implode("\n", $m['address'])],
            'manufacturer.phone' => ['label' => 'Phone', 'default' => $m['phone']],
            'manufacturer.whatsapp' => ['label' => 'WhatsApp', 'default' => $m['whatsapp']],
            'manufacturer.email' => ['label' => 'E-mail', 'type' => 'email', 'default' => 'support@hibra.org'],
            '#developer' => ['heading' => 'Developer', 'help' => 'The company that builds HibraOS.'],
            'developer.name' => ['label' => 'Company name', 'default' => $d['name']],
            'developer.address' => ['label' => 'Address', 'help' => 'One line per row', 'type' => 'textarea', 'default' => implode("\n", $d['address'])],
            'developer.email' => ['label' => 'E-mail', 'type' => 'email', 'default' => $d['email']],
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
            '#sessions' => ['heading' => 'Sessions', 'help' => 'How long a signed-in admin stays signed in.'],
            'security.session_minutes' => ['label' => 'Sign out after', 'help' => 'Minutes without activity', 'type' => 'number', 'min' => 5, 'max' => 720, 'default' => '60'],
            'security.session_max_hours' => ['label' => 'Longest session', 'help' => 'Hours, even while active. 0: no limit', 'type' => 'number', 'min' => 0, 'max' => 168, 'default' => '12'],
            'security.single_session' => ['label' => 'Devices per account', 'type' => 'select', 'default' => 'many', 'options' => ['many' => 'Several devices at once', 'one' => 'One device: a new sign-in signs out the others']],
            'security.bind_ip' => ['label' => 'When the address changes', 'help' => 'The address a session signed in from', 'type' => 'select', 'default' => 'keep', 'options' => ['keep' => 'Stay signed in', 'out' => 'Sign out']],
            '#signin' => ['heading' => 'Sign-in', 'help' => 'Every team account also needs a code from an authenticator app.'],
            'security.attempts' => ['label' => 'Wrong passwords allowed', 'help' => 'Per address and e-mail, before a lock', 'type' => 'number', 'min' => 3, 'max' => 20, 'default' => '5'],
            'security.lock_minutes' => ['label' => 'Lock lasts', 'help' => 'Minutes', 'type' => 'number', 'min' => 1, 'max' => 1440, 'default' => '1'],
            'security.code_attempts' => ['label' => 'Wrong codes allowed', 'help' => 'Two-step codes, before a lock', 'type' => 'number', 'min' => 3, 'max' => 20, 'default' => '5'],
            'security.code_lock_minutes' => ['label' => 'Code lock lasts', 'help' => 'Minutes', 'type' => 'number', 'min' => 1, 'max' => 1440, 'default' => '5'],
            '#passwords' => ['heading' => 'Passwords', 'help' => 'For team accounts, checked when a password is set.'],
            'security.password_min' => ['label' => 'Shortest password', 'help' => 'Characters', 'type' => 'number', 'min' => 10, 'max' => 64, 'default' => '12'],
            'security.password_mix' => ['label' => 'Must contain', 'type' => 'select', 'default' => 'any', 'options' => ['any' => 'Any characters', 'letters_numbers' => 'Letters and numbers', 'all' => 'Upper and lower case, numbers and symbols']],
            'security.password_days' => ['label' => 'Change every', 'type' => 'select', 'default' => '0', 'options' => ['0' => 'Never asked', '90' => '90 days', '180' => '180 days', '365' => '365 days']],
            '#access' => ['heading' => 'Access and records'],
            'security.admin_ips' => ['label' => 'Admin only from', 'help' => 'Addresses or ranges, one per row. Empty: from anywhere', 'type' => 'textarea', 'default' => ''],
            'security.alert_email' => ['label' => 'Send alerts to', 'help' => 'An e-mail when a sign-in is locked. Empty: none', 'type' => 'email', 'default' => ''],
            'security.log_days' => ['label' => 'Keep logs', 'help' => 'Change and sign-in logs', 'type' => 'select', 'default' => '0', 'options' => ['0' => 'For ever', '365' => '1 year', '730' => '2 years', '1825' => '5 years']],
        ]],
        'api' => ['title' => 'API', 'fields' => [
            '#api' => ['heading' => 'API', 'help' => 'What firewalls and the public website call. Every call carries a key made below.'],
            'site.api_url' => ['label' => 'API address', 'help' => 'What firewalls call', 'type' => 'url', 'default' => 'https://api.hibra.org'],
            'api.enabled' => ['label' => 'Calls', 'type' => 'select', 'default' => 'on', 'options' => ['on' => 'Accepted', 'off' => 'Refused, all of them']],
            'api.rate' => ['label' => 'Calls a minute', 'help' => 'For each key', 'type' => 'number', 'min' => 5, 'max' => 6000, 'default' => '30'],
            'api.allow_ips' => ['label' => 'Only from', 'help' => 'Addresses or ranges, one per row. Empty: from anywhere', 'type' => 'textarea', 'default' => ''],
            'api.key_days' => ['label' => 'Keys stop working after', 'type' => 'select', 'default' => '0', 'options' => ['0' => 'Never', '90' => '90 days', '180' => '180 days', '365' => '365 days']],
            '#accepts' => ['heading' => 'What the API accepts'],
            'api.applications' => ['label' => 'Partner applications', 'help' => 'Sent from the Partner Application page', 'type' => 'select', 'default' => 'on', 'options' => ['on' => 'Accepted', 'off' => 'Refused']],
            'api.activations' => ['label' => 'Firewall activations', 'help' => 'Licence keys and trials from firewalls; needs no API key', 'type' => 'select', 'default' => 'on', 'options' => ['on' => 'Accepted', 'off' => 'Refused']],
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
    ],
];
