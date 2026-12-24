<?php

namespace App\Admin;

use App\Models;

// Every list-and-form page of the admin, described once. The shared
// controller and views read this; actions special to a page live in
// App\Http\Controllers\Admin\ActionController.
//
// column 'as': strong, pill, date, datetime, ago, bytes, mono, count, hash, wrap
// field 'type': text, email, url, textarea, select, belongs, date, number, bool, file, mono
class Resources
{
    public const SECTORS = ['education' => 'Education', 'government' => 'Government', 'healthcare' => 'Healthcare', 'business' => 'Business', 'home' => 'Home', 'other' => 'Other'];

    public static function all(): array
    {
        $yes = ['1' => ['Yes', 'ok'], '0' => ['No', 'nt']];
        $blue = fn (array $list) => array_map(fn ($s) => [$s, 'blue'], $list);
        $roles = ['officer' => 'Officer in charge', 'network' => 'Network engineer', 'emergency' => 'Emergency', 'billing' => 'Billing', 'other' => 'Other'];
        $tiers = ['registered' => 'Registered', 'silver' => 'Silver', 'gold' => 'Gold', 'platinum' => 'Platinum'];
        $cats = ['brochure' => 'Brochure', 'datasheet' => 'Datasheet', 'logo' => 'Logo', 'slides' => 'Slides', 'video' => 'Video', 'other' => 'Other'];
        $kinds = ['attack' => 'Attack', 'scan' => 'Port scan', 'bruteforce' => 'Password guessing', 'malware' => 'Malware', 'other' => 'Other'];
        $sev = ['critical' => 'Critical', 'high' => 'High', 'medium' => 'Medium', 'low' => 'Low'];
        $publish = ['draft' => 'Draft', 'published' => 'Published'];
        $notes = ['label' => 'Notes', 'type' => 'textarea', 'rules' => 'nullable|max:2000'];

        return [
            // Firewalls
            'firewalls' => [
                'model' => Models\Firewall::class, 'area' => 'firewalls.all', 'group' => 'Firewalls',
                'title' => 'All firewalls', 'single' => 'firewall',
                'intro' => 'Every HibraOS firewall that has activated or been added by hand.',
                'with' => ['organisation', 'licence'], 'order' => ['last_seen_at', 'desc'],
                'search' => ['uid', 'hostname', 'last_ip'],
                'filters' => ['state' => ['label' => 'State', 'options' => ['online' => 'Online', 'offline' => 'Offline', 'quiet' => 'Quiet for 7 days', 'gone' => 'Quiet for 30 days', 'copy' => 'May be copied', 'private' => 'Private (no daily check)', 'trial' => 'On trial', 'licensed' => 'Licensed']]],
                'columns' => [
                    ['hostname', 'Firewall', 'strong', 'sub' => 'uid'],
                    ['organisation.name', 'Organisation'],
                    ['model', 'Model'], ['version', 'Version', 'mono'],
                    ['state', 'State', 'pill', 'map' => ['online' => ['Online', 'ok'], 'seen' => ['Checking in', 'ok'], 'quiet' => ['Quiet 7+ days', 'warn'], 'gone' => ['Quiet 30+ days', 'bad'], 'copy' => ['May be copied', 'bad'], 'private' => ['Private', 'blue'], 'unknown' => ['Never seen', 'nt']]],
                    ['licence_state', 'Licence', 'pill', 'map' => ['licensed' => ['Licensed', 'ok'], 'trial' => ['Trial', 'warn'], 'ended' => ['Trial ended', 'bad'], 'none' => ['None', 'nt']]],
                    ['last_seen_at', 'Last seen', 'ago'], ['last_ip', 'Address', 'mono'],
                ],
                'fields' => [
                    'uid' => ['label' => 'Hardware ID', 'help' => 'What the firewall reports about itself', 'type' => 'mono', 'rules' => 'required|max:80|unique:firewalls,uid,{id}'],
                    'hostname' => ['label' => 'Name', 'rules' => 'nullable|max:200'],
                    'model' => ['label' => 'Model', 'rules' => 'nullable|max:60'],
                    'version' => ['label' => 'HibraOS version', 'rules' => 'nullable|max:40'],
                    'organisation_id' => ['label' => 'Organisation', 'type' => 'belongs', 'model' => Models\Organisation::class],
                    'licence_id' => ['label' => 'Licence', 'type' => 'belongs', 'model' => Models\Licence::class, 'show' => 'key'],
                    'sharing' => ['label' => 'Shares threat data', 'help' => 'Only when the customer turned it on', 'type' => 'bool'],
                    'notes' => $notes,
                ],
                'actions' => ['clearcopy'],
            ],
            'licences' => [
                'model' => Models\Licence::class, 'area' => 'firewalls.activations', 'group' => 'Firewalls',
                'title' => 'Activations', 'single' => 'licence', 'tab' => 'Licences', 'tabs' => ['licences', 'activations'],
                'intro' => 'Licence keys, and every activation a firewall has asked for.',
                'with' => ['organisation', 'partner', 'firewall'], 'order' => ['id', 'desc'],
                'search' => ['key', 'model'],
                'filters' => ['status' => ['label' => 'Status', 'options' => ['registered' => 'No licence yet', 'attached' => 'Added to another key', 'unused' => 'Not used yet', 'active' => 'Active', 'ending' => 'Ends within 30 days', 'suspended' => 'Suspended', 'expired' => 'Expired']]],
                'columns' => [
                    ['key', 'Key', 'mono'], ['organisation.name', 'Organisation'], ['partner.name', 'Sold by'], ['model', 'Model'],
                    ['months', 'Months', 'count'], ['ends_on', 'Ends', 'date'], ['firewall.hostname', 'Firewall'],
                    ['status', 'Status', 'pill', 'map' => ['registered' => ['No licence yet', 'warn'], 'attached' => ['Added to another key', 'nt'], 'unused' => ['Not used yet', 'blue'], 'active' => ['Active', 'ok'], 'suspended' => ['Suspended', 'bad'], 'expired' => ['Expired', 'nt']]],
                ],
                'fields' => [
                    'organisation_id' => ['label' => 'Organisation', 'type' => 'belongs', 'model' => Models\Organisation::class],
                    'partner_id' => ['label' => 'Sold by', 'type' => 'belongs', 'model' => Models\Partner::class],
                    'model' => ['label' => 'Model', 'help' => 'The appliance or edition it is for', 'rules' => 'nullable|max:60'],
                    'months' => ['label' => 'Length', 'help' => 'Months from first activation; 0 for a registered key with no licence yet', 'type' => 'number', 'rules' => 'required|integer|min:0|max:120', 'default' => 12],
                    'notes' => $notes,
                ],
                'actions' => ['renew', 'suspend'],
            ],
            'activations' => [
                'model' => Models\Activation::class, 'area' => 'firewalls.activations', 'group' => 'Firewalls',
                'title' => 'Activations', 'tab' => 'History', 'tabs' => ['licences', 'activations'], 'readonly' => true,
                'intro' => 'Licence keys, and every activation a firewall has asked for.',
                'with' => ['firewall'], 'order' => ['id', 'desc'], 'search' => ['uid', 'licence_key', 'ip'],
                'filters' => ['result' => ['label' => 'Result', 'options' => ['activated' => 'Activated', 'trial' => 'Trial started', 'refused' => 'Refused']]],
                'columns' => [
                    ['created_at', 'Time', 'datetime'], ['firewall.hostname', 'Firewall', 'strong', 'sub' => 'uid'], ['licence_key', 'Key', 'mono'],
                    ['result', 'Result', 'pill', 'map' => ['activated' => ['Activated', 'ok'], 'trial' => ['Trial started', 'blue'], 'refused' => ['Refused', 'bad']]],
                    ['reason', 'Why', 'wrap'], ['ip', 'From', 'mono'],
                ],
            ],
            'trials' => [
                'model' => Models\Firewall::class, 'area' => 'firewalls.trials', 'group' => 'Firewalls',
                'title' => 'Trials', 'readonly' => true, 'scope' => 'trials',
                'intro' => 'Firewalls running the 30-day trial without a licence. The network is never cut off when a trial ends.',
                'with' => ['organisation'], 'order' => ['trial_ends_at', 'asc'], 'search' => ['uid', 'hostname'],
                'columns' => [
                    ['hostname', 'Firewall', 'strong', 'sub' => 'uid'], ['organisation.name', 'Organisation'],
                    ['trial_ends_at', 'Trial ends', 'date'], ['trial_left', 'Left', 'pill', 'map' => []], ['last_seen_at', 'Last seen', 'ago'],
                ],
                'actions' => ['extend', 'end'],
            ],
            'public-names' => [
                'model' => Models\PublicName::class, 'area' => 'firewalls.names', 'group' => 'Firewalls',
                'title' => 'Public names', 'single' => 'public name',
                'intro' => 'Names under the firewall domain, kept in Cloudflare, so a customer reaches their firewall by name.',
                'with' => ['firewall'], 'order' => ['name', 'asc'], 'search' => ['name', 'ip'],
                'columns' => [
                    ['fqdn', 'Name', 'mono'], ['firewall.hostname', 'Firewall'], ['ip', 'Points to', 'mono'], ['proxied', 'Through Cloudflare', 'pill', 'map' => $yes],
                    ['status', 'Cloudflare', 'pill', 'map' => ['pending' => ['Not sent', 'warn'], 'synced' => ['In Cloudflare', 'ok'], 'failed' => ['Failed', 'bad']]],
                    ['synced_at', 'Sent', 'ago'],
                ],
                'fields' => [
                    'name' => ['label' => 'Name', 'help' => 'Small letters, digits and dashes; becomes name.fw.domain', 'type' => 'mono', 'rules' => ['required', 'max:63', 'regex:/^[a-z0-9]([a-z0-9-]*[a-z0-9])?$/', 'unique:public_names,name,{id}']],
                    'firewall_id' => ['label' => 'Firewall', 'type' => 'belongs', 'model' => Models\Firewall::class, 'show' => 'hostname'],
                    'ip' => ['label' => 'Address', 'help' => 'The firewall\'s public IPv4 or IPv6 address', 'type' => 'mono', 'rules' => 'required|ip'],
                    'proxied' => ['label' => 'Through Cloudflare', 'help' => 'Leave off for a firewall: VPN and admin need the real address', 'type' => 'bool'],
                ],
                'actions' => ['sync'],
            ],

            // Plugins
            'plugins' => [
                'model' => Models\Plugin::class, 'area' => 'plugins.plugins', 'group' => 'Plugins',
                'title' => 'Plugins', 'single' => 'plugin',
                'intro' => 'Plugins firewalls run on a subscription, and what each costs a partner in coins. Customers see no price.',
                'counts' => ['subscriptions'], 'order' => ['name', 'asc'], 'search' => ['name', 'slug'],
                'columns' => [
                    ['name', 'Plugin', 'strong', 'sub' => 'about'], ['slug', 'ID', 'mono'], ['coins', 'Coins a year'],
                    ['subscriptions_count', 'Firewalls', 'count'], ['offered', 'Offered', 'pill', 'map' => $yes],
                ],
                'fields' => [
                    'name' => ['label' => 'Name', 'rules' => 'required|max:80'],
                    'slug' => ['label' => 'ID', 'help' => 'The name the firewall knows it by; do not change it once firewalls have it', 'type' => 'mono', 'rules' => ['required', 'max:40', 'regex:/^[a-z0-9]([a-z0-9-]*[a-z0-9])?$/', 'unique:plugins,slug,{id}']],
                    'about' => ['label' => 'In one line', 'rules' => 'nullable|max:250'],
                    'coins' => ['label' => 'Coins a year', 'help' => 'For one firewall for 12 months. An offered plugin needs one; 0 makes it free', 'type' => 'number', 'rules' => 'nullable|required_if_accepted:offered|integer|min:0|max:1000000'],
                    'offered' => ['label' => 'Offered', 'help' => 'Firewalls can start the 30-day trial', 'type' => 'bool'],
                ],
            ],
            'subscriptions' => [
                'model' => Models\PluginSubscription::class, 'area' => 'plugins.subscriptions', 'group' => 'Plugins',
                'title' => 'Subscriptions', 'readonly' => true,
                'intro' => 'Each plugin on each firewall: on its 30-day trial, turned on, or ended.',
                'with' => ['plugin', 'firewall.organisation', 'partner'], 'order' => ['ends_on', 'asc'],
                'filters' => ['trial' => ['label' => 'Kind', 'options' => ['1' => 'Trial', '0' => 'Turned on']]],
                'columns' => [
                    ['plugin.name', 'Plugin', 'strong'], ['firewall.hostname', 'Firewall', 'strong', 'sub' => 'firewall.uid'], ['firewall.organisation.name', 'Organisation'],
                    ['partner.name', 'Turned on by'], ['ends_on', 'Last day', 'date'],
                    ['standing', 'State', 'pill', 'map' => ['trial' => ['Trial', 'warn'], 'active' => ['On', 'ok'], 'ended' => ['Ended', 'bad']]],
                ],
                'actions' => ['plugin'],
            ],
            'coins' => [
                'model' => Models\CoinEntry::class, 'area' => 'plugins.coins', 'group' => 'Plugins',
                'title' => 'Coins', 'single' => 'coins', 'addonly' => true,
                'intro' => 'Coins partners bought and used. A line is never changed: put a mistake right with another one.',
                'with' => ['partner', 'user'], 'order' => ['id', 'desc'], 'search' => ['reference'],
                'filters' => ['kind' => ['label' => 'Kind', 'options' => ['bought' => 'Bought', 'spent' => 'Used', 'corrected' => 'Corrected']]],
                'columns' => [
                    ['created_at', 'Time', 'datetime'], ['partner.name', 'Partner', 'strong'],
                    ['kind', 'Kind', 'pill', 'map' => ['bought' => ['Bought', 'ok'], 'spent' => ['Used', 'blue'], 'corrected' => ['Corrected', 'warn']]],
                    ['amount', 'Coins', 'count'], ['reference', 'For', 'wrap'], ['user.name', 'By'],
                ],
                'fields' => [
                    'partner_id' => ['label' => 'Partner', 'type' => 'belongs', 'model' => Models\Partner::class, 'rules' => 'required'],
                    'amount' => ['label' => 'Coins', 'help' => 'A number below 0 takes coins back', 'type' => 'number', 'rules' => 'required|integer|min:-1000000|max:1000000'],
                    'reference' => ['label' => 'Reference', 'help' => 'The invoice, or why; the partner sees it', 'rules' => 'nullable|max:120'],
                ],
            ],

            // Customers
            'organisations' => [
                'model' => Models\Organisation::class, 'area' => 'customers.organisations', 'group' => 'Customers',
                'title' => 'Organisations', 'single' => 'organisation',
                'intro' => 'Schools, offices, companies and homes that run HibraOS.',
                'with' => ['partner'], 'counts' => ['firewalls', 'contacts'], 'order' => ['name', 'asc'], 'search' => ['name', 'registration', 'email'],
                'filters' => ['sector' => ['label' => 'Sector', 'options' => self::SECTORS]],
                'columns' => [
                    ['name', 'Organisation', 'strong', 'sub' => 'email'], ['sector', 'Sector', 'pill', 'map' => $blue(self::SECTORS)],
                    ['state', 'State'], ['partner.name', 'Partner'], ['firewalls_count', 'Firewalls', 'count'], ['contacts_count', 'Contacts', 'count'],
                ],
                'fields' => [
                    'name' => ['label' => 'Name', 'rules' => 'required|max:200'],
                    'sector' => ['label' => 'Sector', 'type' => 'select', 'options' => self::SECTORS, 'rules' => 'required'],
                    'registration' => ['label' => 'Registration number', 'rules' => 'nullable|max:80'],
                    'address' => ['label' => 'Address', 'type' => 'textarea', 'rules' => 'nullable|max:500'],
                    'state' => ['label' => 'State', 'rules' => 'nullable|max:80'],
                    'country' => ['label' => 'Country', 'type' => 'country', 'rules' => 'nullable|max:80', 'default' => rescue(fn () => \App\Models\Setting::get('site.country', 'Malaysia'), 'Malaysia', false)],
                    'phone' => ['label' => 'Phone', 'rules' => 'nullable|max:40'],
                    'email' => ['label' => 'E-mail', 'type' => 'email', 'rules' => 'nullable|email|max:250'],
                    'partner_id' => ['label' => 'Partner', 'help' => 'Who sold it and looks after it', 'type' => 'belongs', 'model' => Models\Partner::class],
                    'notes' => $notes,
                ],
            ],
            'contacts' => [
                'model' => Models\Contact::class, 'area' => 'customers.contacts', 'group' => 'Customers',
                'title' => 'Contacts', 'single' => 'contact',
                'intro' => 'The people to call at each organisation, and who to call in an emergency.',
                'with' => ['organisation'], 'order' => ['name', 'asc'], 'search' => ['name', 'email', 'phone'],
                'filters' => ['role' => ['label' => 'Role', 'options' => $roles]],
                'columns' => [
                    ['name', 'Name', 'strong', 'sub' => 'email'], ['organisation.name', 'Organisation'],
                    ['role', 'Role', 'pill', 'map' => $blue($roles)], ['phone', 'Phone'],
                ],
                'fields' => [
                    'organisation_id' => ['label' => 'Organisation', 'type' => 'belongs', 'model' => Models\Organisation::class, 'rules' => 'required'],
                    'name' => ['label' => 'Name', 'rules' => 'required|max:120'],
                    'role' => ['label' => 'Role', 'type' => 'select', 'options' => $roles, 'rules' => 'required'],
                    'email' => ['label' => 'E-mail', 'type' => 'email', 'rules' => 'nullable|email|max:250'],
                    'phone' => ['label' => 'Phone', 'rules' => 'nullable|max:40'],
                    'notes' => $notes,
                ],
            ],

            // Partners
            'partners' => [
                'model' => Models\Partner::class, 'area' => 'partners.partners', 'group' => 'Partners',
                'title' => 'Partners', 'single' => 'partner',
                'intro' => 'Resellers and installers. Listed partners show in the Partner Locator on hibra.org.',
                'counts' => ['organisations'], 'order' => ['name', 'asc'], 'search' => ['name', 'email', 'city', 'state'],
                'filters' => [
                    'tier' => ['label' => 'Level', 'options' => $tiers],
                    'status' => ['label' => 'Status', 'options' => ['active' => 'Active', 'suspended' => 'Suspended']],
                ],
                'columns' => [
                    ['name', 'Partner', 'strong', 'sub' => 'email'], ['tier', 'Level', 'pill', 'map' => $blue($tiers)],
                    ['earned', 'Earned', 'pill', 'map' => $blue($tiers)], ['city', 'City'], ['organisations_count', 'Customers', 'count'], ['coins_balance', 'Coins', 'count'], ['listed', 'In locator', 'pill', 'map' => $yes], ['logo_state', 'Logo', 'pill', 'map' => ['none' => ['None', 'nt'], 'shown' => ['Shown', 'ok'], 'new' => ['New one waiting', 'warn']]],
                    ['status', 'Status', 'pill', 'map' => ['active' => ['Active', 'ok'], 'suspended' => ['Suspended', 'nt']]],
                ],
                'fields' => [
                    'name' => ['label' => 'Company', 'rules' => 'required|max:200'],
                    'tier' => ['label' => 'Level', 'type' => 'select', 'options' => $tiers, 'rules' => 'required', 'help' => 'Partners > Levels shows the level each partner has earned'],
                    'trained_staff' => ['label' => 'Staff who passed Training', 'type' => 'number', 'rules' => 'nullable|integer|min:0|max:10000', 'default' => 0],
                    'own_support' => ['label' => 'Gives its own first-line support', 'type' => 'bool'],
                    'contact_name' => ['label' => 'Person in charge', 'rules' => 'nullable|max:120'],
                    'email' => ['label' => 'E-mail', 'type' => 'email', 'rules' => 'nullable|email|max:250'],
                    'phone' => ['label' => 'Phone', 'rules' => 'nullable|max:40'],
                    'website' => ['label' => 'Website', 'type' => 'url', 'rules' => 'nullable|url|max:250'],
                    'logo' => ['label' => 'Logo', 'help' => 'PNG, up to 2 MB; shown in the Partner Locator', 'type' => 'logo', 'rules' => ['nullable', ...Models\Partner::LOGO_RULES]],
                    'activities' => ['label' => 'What they do', 'type' => 'ticks', 'options' => config('partners.activities')],
                    'sectors' => ['label' => 'Who they serve', 'type' => 'ticks', 'options' => config('partners.sectors')],
                    'address' => ['label' => 'Address', 'type' => 'textarea', 'rules' => 'nullable|max:500'],
                    'city' => ['label' => 'City', 'rules' => 'nullable|max:80'],
                    'state' => ['label' => 'State', 'rules' => 'nullable|max:80'],
                    'country' => ['label' => 'Country', 'type' => 'country', 'rules' => 'nullable|max:80', 'default' => rescue(fn () => \App\Models\Setting::get('site.country', 'Malaysia'), 'Malaysia', false)],
                    'lat' => ['label' => 'Map spot: latitude', 'help' => 'Leave empty to place the pin in the state or country; in Google Maps, right-click the office to copy it', 'type' => 'decimal', 'rules' => 'nullable|numeric|between:-90,90'],
                    'lon' => ['label' => 'Map spot: longitude', 'type' => 'decimal', 'rules' => 'nullable|numeric|between:-180,180'],
                    'listed' => ['label' => 'Show in Partner Locator', 'type' => 'bool'],
                    'status' => ['label' => 'Status', 'type' => 'select', 'options' => ['active' => 'Active', 'suspended' => 'Suspended'], 'rules' => 'required'],
                    'notes' => $notes,
                ],
                'actions' => ['logo'],
            ],
            'applications' => [
                'model' => Models\PartnerApplication::class, 'area' => 'partners.applications', 'group' => 'Partners',
                'title' => 'Applications', 'readonly' => true,
                'intro' => 'Companies that asked to become partners through hibra.org. Approving one adds it to Partners.',
                'with' => ['reviewer'], 'order' => ['id', 'desc'], 'search' => ['company', 'contact_name', 'email'],
                'filters' => ['status' => ['label' => 'Status', 'options' => ['new' => 'Waiting', 'approved' => 'Approved', 'rejected' => 'Turned down']]],
                'columns' => [
                    ['company', 'Company', 'strong', 'sub' => 'where'], ['contact_name', 'Person', 'strong', 'sub' => 'email', 'sub2' => 'reach'],
                    ['does', 'What they do', 'wrap'], ['message', 'Message', 'wrap'],
                    ['created_at', 'Sent', 'date'],
                    ['status', 'Status', 'pill', 'map' => ['new' => ['Waiting', 'warn'], 'approved' => ['Approved', 'ok'], 'rejected' => ['Turned down', 'nt']]],
                ],
                'actions' => ['approve', 'reject', 'applogo'],
            ],
            'kit' => [
                'model' => Models\MarketingAsset::class, 'area' => 'partners.kit', 'group' => 'Partners',
                'title' => 'Marketing Kit', 'single' => 'file',
                'intro' => 'Brochures, datasheets, logos and slides partners download from their area.',
                'order' => ['id', 'desc'], 'search' => ['title', 'file_name'],
                'filters' => ['category' => ['label' => 'Kind', 'options' => $cats]],
                'columns' => [
                    ['title', 'Title', 'strong', 'sub' => 'file_name'], ['category', 'Kind', 'pill', 'map' => $blue($cats)],
                    ['audience', 'For', 'pill', 'map' => ['all' => ['All partners', 'nt'], 'gold' => ['Gold and up', 'warn']]],
                    ['size_bytes', 'Size', 'bytes'], ['downloads', 'Downloads', 'count'], ['updated_at', 'Updated', 'date'],
                ],
                'fields' => [
                    'title' => ['label' => 'Title', 'rules' => 'required|max:200'],
                    'category' => ['label' => 'Kind', 'type' => 'select', 'options' => $cats, 'rules' => 'required'],
                    'audience' => ['label' => 'For', 'type' => 'select', 'options' => ['all' => 'All partners', 'gold' => 'Gold and Platinum only'], 'rules' => 'required'],
                    'file' => ['label' => 'File', 'help' => 'PDF, image, slides, zip or video, up to 50 MB', 'type' => 'file', 'rules' => 'file|max:51200|mimes:pdf,png,jpg,jpeg,svg,zip,pptx,ppt,key,mp4,ai,eps'],
                    'notes' => $notes,
                ],
                'actions' => ['download'],
            ],

            // Releases
            'releases' => [
                'model' => Models\Release::class, 'area' => 'releases.iso', 'group' => 'Releases',
                'title' => 'ISO files', 'single' => 'release',
                'intro' => 'HibraOS installer images. Customers see only published ones.',
                'counts' => ['downloads'], 'order' => ['released_on', 'desc'], 'search' => ['version', 'file_name'],
                'filters' => ['channel' => ['label' => 'Channel', 'options' => ['stable' => 'Stable', 'beta' => 'Beta']]],
                'columns' => [
                    ['version', 'Version', 'strong', 'sub' => 'file_name'], ['channel', 'Channel', 'pill', 'map' => ['stable' => ['Stable', 'ok'], 'beta' => ['Beta', 'warn']]],
                    ['released_on', 'Released', 'date'], ['size_bytes', 'Size', 'bytes'], ['sha256', 'SHA-256', 'hash'],
                    ['downloads_count', 'Downloads', 'count'], ['published', 'Published', 'pill', 'map' => $yes],
                ],
                'fields' => [
                    'version' => ['label' => 'Version', 'rules' => 'required|max:40'],
                    'channel' => ['label' => 'Channel', 'type' => 'select', 'options' => ['stable' => 'Stable', 'beta' => 'Beta'], 'rules' => 'required'],
                    'released_on' => ['label' => 'Release date', 'type' => 'date', 'rules' => 'nullable|date'],
                    'file_name' => ['label' => 'File name', 'type' => 'mono', 'rules' => 'nullable|max:200'],
                    'url' => ['label' => 'Download address', 'help' => 'Where the ISO is kept; customers get it through the portal', 'type' => 'url', 'rules' => 'nullable|url|max:250'],
                    'size_bytes' => ['label' => 'Size in bytes', 'type' => 'number', 'rules' => 'nullable|integer|min:0'],
                    'sha256' => ['label' => 'SHA-256', 'help' => 'So customers can check the file', 'type' => 'mono', 'rules' => ['nullable', 'regex:/^[0-9a-fA-F]{64}$/']],
                    'notes' => ['label' => 'Notes', 'type' => 'textarea', 'rules' => 'nullable|max:4000'],
                    'published' => ['label' => 'Published', 'type' => 'bool'],
                ],
            ],
            'downloads' => [
                'model' => Models\Download::class, 'area' => 'releases.downloads', 'group' => 'Releases',
                'title' => 'Downloads', 'readonly' => true,
                'intro' => 'Every ISO download from the portal: which release, who and from where.',
                'with' => ['release', 'user', 'organisation'], 'order' => ['id', 'desc'], 'search' => ['ip'],
                'columns' => [
                    ['created_at', 'Time', 'datetime'], ['release.version', 'Release', 'strong'], ['user.name', 'Who'], ['organisation.name', 'Organisation'], ['ip', 'From', 'mono'],
                ],
            ],

            // Threat Map
            'threats' => [
                'model' => Models\ThreatReport::class, 'area' => 'threats.shared', 'group' => 'Threat Map',
                'title' => 'Shared data', 'readonly' => true,
                'intro' => 'Attacks reported by firewalls whose owners chose to share. It feeds the Threat Map on hibra.org.',
                'with' => ['firewall'], 'order' => ['last_seen', 'desc'], 'search' => ['source_ip', 'country'],
                'filters' => ['kind' => ['label' => 'Kind', 'options' => $kinds]],
                'columns' => [
                    ['last_seen', 'Last seen', 'datetime'], ['source_ip', 'Source', 'mono'], ['country', 'Country'],
                    ['kind', 'Kind', 'pill', 'map' => array_map(fn ($s) => [$s, 'bad'], $kinds)], ['port', 'Port', 'mono'], ['hits', 'Hits', 'count'], ['firewall.hostname', 'Reported by'],
                ],
                'actions' => ['prune'],
            ],
            'sources' => [
                'model' => Models\Firewall::class, 'area' => 'threats.sources', 'group' => 'Threat Map',
                'title' => 'Sources', 'readonly' => true, 'scope' => 'sharing',
                'intro' => 'Firewalls whose owners turned on sharing. Sharing stays off until the owner turns it on.',
                'with' => ['organisation'], 'counts' => ['reports'], 'order' => ['sharing_since', 'desc'], 'search' => ['hostname', 'uid'],
                'columns' => [
                    ['hostname', 'Firewall', 'strong', 'sub' => 'uid'], ['organisation.name', 'Organisation'], ['sharing_since', 'Sharing since', 'date'],
                    ['reports_count', 'Reports', 'count'], ['last_seen_at', 'Last seen', 'ago'],
                ],
            ],

            'patterns' => [
                'model' => Models\PatternReport::class, 'area' => 'threats.patterns', 'group' => 'Threat Map',
                'title' => 'Patterns', 'single' => 'pattern', 'noadd' => true,
                'intro' => 'What the own WAF rules of firewalls look for, from firewalls whose admin chose to send them. Study each, and put the good ones into the rule pack every firewall gets. No address of a visitor is here, and none is sent.',
                'with' => ['firewall'], 'order' => ['updated_at', 'desc'], 'search' => ['value', 'path'],
                'filters' => ['status' => ['label' => 'Status', 'options' => Models\PatternReport::STATUSES]],
                'columns' => [
                    ['updated_at', 'Received', 'datetime'], ['says', 'Pattern', 'wrap'], ['met_of', 'Met in a flood'],
                    ['firewalls', 'Firewalls', 'count'], ['firewall.hostname', 'Sent by'],
                    ['status', 'Status', 'pill', 'map' => ['new' => ['Waiting', 'warn'], 'studying' => ['Being studied', 'blue'], 'accepted' => ['In the rule pack', 'ok'], 'rejected' => ['Not used', 'nt']]],
                ],
                'facts' => [['says', 'Pattern'], ['as_rule', 'As the firewall holds it'], ['met_of', 'Met in a flood'], ['flood', 'That flood'], ['firewalls', 'Firewalls that sent it'], ['from', 'Sent by']],
                'fields' => [
                    'status' => ['label' => 'Status', 'type' => 'select', 'options' => Models\PatternReport::STATUSES, 'rules' => 'required'],
                    'note' => ['label' => 'Notes', 'help' => 'What you found, and the number of the rule it became', 'type' => 'textarea', 'rules' => 'nullable|max:2000'],
                ],
            ],

            // Content
            'advisories' => [
                'model' => Models\Advisory::class, 'area' => 'content.advisories', 'group' => 'Content',
                'title' => 'Security Advisories', 'single' => 'advisory',
                'intro' => 'Weaknesses found in HibraOS and how to fix them. Published ones show on hibra.org.',
                'order' => ['id', 'desc'], 'search' => ['code', 'title'],
                'filters' => ['severity' => ['label' => 'Severity', 'options' => $sev], 'status' => ['label' => 'Status', 'options' => $publish]],
                'columns' => [
                    ['code', 'Code', 'mono'], ['title', 'Title', 'strong'],
                    ['severity', 'Severity', 'pill', 'map' => ['critical' => ['Critical', 'bad'], 'high' => ['High', 'bad'], 'medium' => ['Medium', 'warn'], 'low' => ['Low', 'nt']]],
                    ['affected', 'Affects'], ['fixed_in', 'Fixed in', 'mono'],
                    ['status', 'Status', 'pill', 'map' => ['draft' => ['Draft', 'nt'], 'published' => ['Published', 'ok']]], ['published_at', 'Published', 'date'],
                ],
                'fields' => [
                    'code' => ['label' => 'Code', 'help' => 'HSA-year-number', 'type' => 'mono', 'rules' => ['required', 'max:20', 'regex:/^HSA-\d{4}-\d{3,}$/', 'unique:advisories,code,{id}'], 'default' => 'next-advisory'],
                    'title' => ['label' => 'Title', 'rules' => 'required|max:200'],
                    'severity' => ['label' => 'Severity', 'type' => 'select', 'options' => $sev, 'rules' => 'required'],
                    'affected' => ['label' => 'Affected versions', 'rules' => 'nullable|max:120'],
                    'fixed_in' => ['label' => 'Fixed in', 'rules' => 'nullable|max:40'],
                    'summary' => ['label' => 'Summary', 'help' => 'One paragraph for the list', 'type' => 'textarea', 'rules' => 'nullable|max:1000'],
                    'body' => ['label' => 'Full text', 'type' => 'textarea', 'rows' => 10, 'rules' => 'nullable|max:30000'],
                    'status' => ['label' => 'Status', 'type' => 'select', 'options' => $publish, 'rules' => 'required'],
                ],
            ],
            'notes' => [
                'model' => Models\ReleaseNote::class, 'area' => 'content.notes', 'group' => 'Content',
                'title' => 'Release Notes', 'single' => 'release note',
                'intro' => 'What changed in each HibraOS version. Published ones show on hibra.org.',
                'order' => ['released_on', 'desc'], 'search' => ['version', 'title'],
                'filters' => ['status' => ['label' => 'Status', 'options' => $publish]],
                'columns' => [
                    ['version', 'Version', 'mono'], ['title', 'Title', 'strong'], ['released_on', 'Released', 'date'],
                    ['status', 'Status', 'pill', 'map' => ['draft' => ['Draft', 'nt'], 'published' => ['Published', 'ok']]],
                ],
                'fields' => [
                    'version' => ['label' => 'Version', 'rules' => 'required|max:40'],
                    'released_on' => ['label' => 'Release date', 'type' => 'date', 'rules' => 'nullable|date'],
                    'title' => ['label' => 'Title', 'rules' => 'required|max:200'],
                    'body' => ['label' => 'What changed', 'help' => 'One change per line', 'type' => 'textarea', 'rows' => 12, 'rules' => 'nullable|max:30000'],
                    'status' => ['label' => 'Status', 'type' => 'select', 'options' => $publish, 'rules' => 'required'],
                ],
            ],
        ];
    }

    public static function get(string $slug): array
    {
        $r = static::all()[$slug] ?? abort(404);

        return $r + ['slug' => $slug, 'readonly' => false, 'noadd' => false, 'addonly' => false, 'facts' => [], 'with' => [], 'counts' => [], 'filters' => [], 'fields' => [], 'actions' => [], 'search' => []];
    }

    // Values worked out from a row rather than read from a column.
    public static function value($row, string $key): mixed
    {
        return match ($key) {
            'state' => method_exists($row, 'checkState') ? $row->checkState() : data_get($row, 'state'),
            'standing' => $row instanceof Models\PluginSubscription ? $row->standing() : null,
            // Turned on by a partner with coins, or by us in the admin; a trial by nobody.
            'partner.name' => data_get($row, 'partner.name') ?? ($row instanceof Models\PluginSubscription && ! $row->trial ? 'HibraOS admin' : null),
            'coins_balance' => Models\CoinEntry::balance($row->id),
            'licence_state' => ! $row->unlicensed() ? 'licensed' : ($row->trial_ends_at ? ($row->trial_ends_at->isFuture() ? 'trial' : 'ended') : 'none'),
            'trial_left' => $row->trial_ends_at?->isFuture() ? max(1, (int) ceil(now()->diffInDays($row->trial_ends_at))).' days' : 'Ended',
            'earned' => $row instanceof Models\Partner ? \App\Support\PartnerLevels::earned($row)['level'] : null,
            'reach' => implode(' · ', array_filter([$row->position, $row->phone])) ?: null,
            'where' => implode(', ', array_filter([$row->city, $row->state, $row->country])) ?: null,
            'does' => trim(implode(', ', array_map(fn ($k) => config('partners.activities.'.$k, $k), $row->activities ?? []))
                .(($row->sectors ?? []) ? ' · for '.implode(', ', array_map(fn ($k) => strtolower(config('partners.sectors.'.$k, $k)), $row->sectors)) : '')
                .($row->staff ? ' · '.config('partners.staff.'.$row->staff, $row->staff).' staff' : '')) ?: null,
            'logo_state' => $row->logo_new_path ? 'new' : ($row->logo_path ? 'shown' : 'none'),
            'says' => $row->says(),
            'as_rule' => $row->asRule(),
            'met_of' => $row->requests ? number_format($row->met).' of '.number_format($row->requests).' requests' : 'No flood to judge it by',
            'flood' => $row->requests ? implode(', ', array_filter([$row->seen_on?->shownDate(), number_format($row->let_through).' let through', number_format($row->addresses).' addresses',
                $row->seconds.' s', 'at most '.number_format($row->peak).' a second'])) : null,
            'firewalls' => $row->firewalls(),
            'from' => $row->firewall ? trim(($row->firewall->hostname ?: $row->firewall->uid).', HibraOS '.($row->version ?: '?').', rule pack '.($row->pack ?: '?')) : 'A firewall that is no longer listed',
            'fqdn' => $row->name.'.fw.'.\App\Models\Setting::get('cloudflare.domain', 'hibraos.com'),
            default => data_get($row, $key),
        };
    }
}
