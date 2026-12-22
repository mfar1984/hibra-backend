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
        // Firewalls activating: 20 tries a minute from one address, 200 an hour.
        \Illuminate\Support\Facades\RateLimiter::for('activate', fn (\Illuminate\Http\Request $r) => [
            \Illuminate\Cache\RateLimiting\Limit::perMinute(20)->by('act-m|'.$r->ip()),
            \Illuminate\Cache\RateLimiting\Limit::perHour(200)->by('act-h|'.$r->ip()),
        ]);
        // Firewalls sending patterns: a firewall sends a few times a day at most.
        \Illuminate\Support\Facades\RateLimiter::for('threats', fn (\Illuminate\Http\Request $r) => [
            \Illuminate\Cache\RateLimiting\Limit::perMinute(12)->by('thr-m|'.$r->ip()),
            \Illuminate\Cache\RateLimiting\Limit::perHour(120)->by('thr-h|'.$r->ip()),
        ]);
        \Illuminate\Support\Facades\RateLimiter::for('patterns', fn (\Illuminate\Http\Request $r) => [
            \Illuminate\Cache\RateLimiting\Limit::perMinute(12)->by('pat-m|'.$r->ip()),
            \Illuminate\Cache\RateLimiting\Limit::perHour(120)->by('pat-h|'.$r->ip()),
        ]);
        // Site links: a waiting firewall asks once a minute; a wrong code is one try of few.
        \Illuminate\Support\Facades\RateLimiter::for('links', fn (\Illuminate\Http\Request $r) => [
            \Illuminate\Cache\RateLimiting\Limit::perMinute(20)->by('lnk-m|'.$r->ip()),
            \Illuminate\Cache\RateLimiting\Limit::perHour(300)->by('lnk-h|'.$r->ip()),
        ]);
        // Registering and setting a password: each sends an e-mail, so few from one address
        // and few to one e-mail address. Typing the code has its own five tries as well.
        \Illuminate\Support\Facades\RateLimiter::for('register', fn (\Illuminate\Http\Request $r) => [
            \Illuminate\Cache\RateLimiting\Limit::perMinute(5)->by('reg-m|'.$r->ip()),
            \Illuminate\Cache\RateLimiting\Limit::perHour(20)->by('reg-h|'.$r->ip()),
            \Illuminate\Cache\RateLimiting\Limit::perHour(5)->by('reg-e|'.mb_strtolower(trim(is_string($r->input('email')) ? $r->input('email') : ''))),
        ]);
        \Illuminate\Support\Facades\RateLimiter::for('register-code', fn (\Illuminate\Http\Request $r) => \Illuminate\Cache\RateLimiting\Limit::perMinute(20)->by('reg-c|'.$r->ip()));
        // Dates and times in the admin follow System > General > Region and display.
        $fmt = fn (string $key, string $def) => rescue(fn () => Setting::get($key, $def), $def, false);
        foreach ([\Illuminate\Support\Carbon::class, \Carbon\CarbonImmutable::class] as $c) {
            $c::macro('shownDate', fn () => $this->format($fmt('site.date_format', 'j M Y')));
            $c::macro('shownTime', fn (bool $seconds = false) => $this->format($fmt('site.date_format', 'j M Y').', '
                .str_replace(':i', $seconds ? ':i:s' : ':i', $fmt('site.time_format', 'H:i'))));
        }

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
