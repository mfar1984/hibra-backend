<?php

namespace App\Providers;

use App\Models\Setting;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    // Settings saved in the admin take the place of the files' defaults.
    public function boot(): void
    {
        rescue(function () {
            if (! \Illuminate\Support\Facades\Schema::hasTable('settings')) {
                return;
            }
            if ($tz = Setting::get('site.timezone')) {
                config(['app.timezone' => $tz]);
                date_default_timezone_set($tz);
            }
            if ($m = (int) Setting::get('security.session_minutes')) {
                config(['session.lifetime' => $m]);
            }
            if (Setting::get('mail.host')) {
                config([
                    'mail.default' => 'smtp',
                    'mail.mailers.smtp.host' => Setting::get('mail.host'),
                    'mail.mailers.smtp.port' => (int) Setting::get('mail.port', 587),
                    'mail.mailers.smtp.scheme' => Setting::get('mail.encryption') === 'ssl' ? 'smtps' : 'smtp',
                    'mail.mailers.smtp.username' => Setting::get('mail.username'),
                    'mail.mailers.smtp.password' => Setting::get('mail.password'),
                    'mail.from.address' => Setting::get('mail.from_address', config('mail.from.address')),
                    'mail.from.name' => Setting::get('mail.from_name', 'HibraOS'),
                ]);
            }
        }, null, false);
    }
}
