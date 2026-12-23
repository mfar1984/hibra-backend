<?php

use App\Http\Controllers\Admin\AccountController;
use App\Http\Controllers\Admin\ActionController;
use App\Http\Controllers\Admin\ResourceController;
use App\Http\Controllers\Admin\AuthController;
use App\Http\Controllers\Admin\LogController;
use App\Http\Controllers\Admin\OverviewController;
use App\Http\Controllers\Admin\ProfileController;
use App\Http\Controllers\Admin\TopBarController;
use App\Http\Controllers\Admin\RoleController;
use App\Http\Controllers\Admin\SettingsController;
use Illuminate\Support\Facades\Route;

// The admin sits on a path of its own (ADMIN_PATH), never on /admin.
Route::prefix(config('admin.path'))->name('admin.')->group(function () {
    Route::get('sign-in', [AuthController::class, 'show'])->name('login');
    Route::post('sign-in', [AuthController::class, 'login'])->middleware('throttle:20,1');
    Route::get('code', [AuthController::class, 'code'])->name('code');
    Route::post('code', [AuthController::class, 'verify'])->middleware('throttle:20,1');
    Route::get('code/set-up', [AuthController::class, 'setup'])->name('code.setup');
    Route::post('code/set-up', [AuthController::class, 'confirm'])->middleware('throttle:20,1');

    Route::middleware('admin')->group(function () {
        Route::post('sign-out', [AuthController::class, 'logout'])->name('logout');
        Route::get('/', OverviewController::class)->name('overview');
        Route::get('me', [ProfileController::class, 'show'])->name('profile');
        Route::get('search', [TopBarController::class, 'search'])->middleware('throttle:60,1')->name('search');
        Route::post('notifications/seen', [TopBarController::class, 'seen'])->name('notifications.seen');
        Route::post('me/password', [ProfileController::class, 'password'])->name('profile.password');
        Route::post('me', [ProfileController::class, 'update'])->name('profile.update');
        Route::post('me/devices/sign-out', [ProfileController::class, 'signOutOthers'])->middleware('throttle:10,1')->name('profile.devices');

        Route::get('partners/levels', [\App\Http\Controllers\Admin\LevelController::class, 'show'])->middleware('admin.can:partners.levels,V')->name('levels');
        Route::post('partners/levels', [\App\Http\Controllers\Admin\LevelController::class, 'update'])->middleware('admin.can:partners.levels,E');
        Route::post('partners/{partner}/level', [\App\Http\Controllers\Admin\LevelController::class, 'apply'])->middleware('admin.can:partners.partners,E')->name('levels.apply');

        foreach (['general', 'integration'] as $page) {
            Route::get("system/$page", [SettingsController::class, 'show'])->defaults('page', $page)->middleware("admin.can:system.$page,V")->name($page);
            Route::post("system/$page", [SettingsController::class, 'update'])->defaults('page', $page)->middleware("admin.can:system.$page,E");
        }
        Route::middleware('admin.can:system.integration,E')->group(function () {
            Route::post('system/integration/test-mail', [SettingsController::class, 'testMail'])->name('integration.mail');
            Route::post('system/integration/check-cloudflare', [SettingsController::class, 'checkCloudflare'])->name('integration.cloudflare');
        });
        Route::post('system/integration/keys', [SettingsController::class, 'createKey'])->middleware('admin.can:system.integration,C')->name('keys.store');
        Route::delete('system/integration/keys/{key}', [SettingsController::class, 'revokeKey'])->middleware('admin.can:system.integration,D')->name('keys.revoke');

        Route::get('system/accounts', [AccountController::class, 'index'])->middleware('admin.can:system.accounts,V')->name('accounts');
        Route::get('system/accounts/new', [AccountController::class, 'create'])->middleware('admin.can:system.accounts,C')->name('accounts.create');
        Route::post('system/accounts', [AccountController::class, 'store'])->middleware('admin.can:system.accounts,C')->name('accounts.store');
        Route::middleware('admin.can:system.accounts,E')->group(function () {
            Route::get('system/accounts/{user}', [AccountController::class, 'edit'])->name('accounts.edit');
            Route::put('system/accounts/{user}', [AccountController::class, 'update'])->name('accounts.update');
            Route::post('system/accounts/{user}/status', [AccountController::class, 'status'])->name('accounts.status');
            Route::post('system/accounts/{user}/reset-code', [AccountController::class, 'resetCode'])->name('accounts.reset-code');
        });
        Route::delete('system/accounts/{user}', [AccountController::class, 'destroy'])->middleware('admin.can:system.accounts,D')->name('accounts.destroy');

        Route::get('system/roles', [RoleController::class, 'index'])->middleware('admin.can:system.roles,V')->name('roles');
        Route::put('system/roles', [RoleController::class, 'update'])->middleware('admin.can:system.roles,E')->name('roles.update');
        Route::post('system/roles', [RoleController::class, 'store'])->middleware('admin.can:system.roles,C')->name('roles.store');
        Route::delete('system/roles/{role}', [RoleController::class, 'destroy'])->middleware('admin.can:system.roles,D')->name('roles.destroy');

        Route::get('system/logging', [LogController::class, 'index'])->middleware('admin.can:system.logging,V')->name('logs');
        Route::get('system/logging/export', [LogController::class, 'export'])->middleware('admin.can:system.logging,V')->name('logs.export');

        // Firewalls, Customers, Partners, Releases, Threat Map and Content:
        // one list-and-form engine (App\Admin\Resources), plus page buttons.
        Route::post('firewalls/activations/{licence}/suspend', [ActionController::class, 'suspend'])->name('act.suspend');
        Route::post('firewalls/activations/{licence}/renew', [ActionController::class, 'renew'])->name('act.renew');
        Route::post('firewalls/all/{firewall}/clear-copy', [ActionController::class, 'clearCopy'])->name('act.clearcopy');
        Route::post('firewalls/trials/{firewall}/extend', [ActionController::class, 'extend'])->name('act.extend');
        Route::post('firewalls/trials/{firewall}/end', [ActionController::class, 'end'])->name('act.end');
        Route::post('firewalls/public-names/{name}/sync', [ActionController::class, 'sync'])->name('act.sync');
        Route::post('partners/applications/{application}/approve', [ActionController::class, 'approve'])->name('act.approve');
        Route::post('partners/applications/{application}/reject', [ActionController::class, 'reject'])->name('act.reject');
        Route::get('partners/kit/{asset}/download', [ActionController::class, 'download'])->name('act.download');
        Route::get('partners/{partner}/logo/{which}', [ActionController::class, 'logo'])->whereIn('which', ['shown', 'new'])->name('act.logo');
        Route::post('partners/{partner}/logo/approve', [ActionController::class, 'logoApprove'])->name('act.logo.approve');
        Route::post('partners/{partner}/logo/reject', [ActionController::class, 'logoReject'])->name('act.logo.reject');
        Route::get('partners/applications/{application}/logo', [ActionController::class, 'appLogo'])->name('act.applogo');
        Route::post('subscriptions/{subscription}/give', [ActionController::class, 'pluginGive'])->name('act.plugin.give');
        Route::post('subscriptions/{subscription}/end', [ActionController::class, 'pluginEnd'])->name('act.plugin.end');
        Route::post('threats/shared/prune', [ActionController::class, 'prune'])->name('act.prune');

        $slugs = array_keys(\App\Admin\Resources::all());
        Route::get('{slug}', [ResourceController::class, 'index'])->whereIn('slug', $slugs)->name('r.index');
        Route::get('{slug}/new', [ResourceController::class, 'create'])->whereIn('slug', $slugs)->name('r.create');
        Route::post('{slug}', [ResourceController::class, 'store'])->whereIn('slug', $slugs)->name('r.store');
        Route::get('{slug}/{id}', [ResourceController::class, 'edit'])->whereIn('slug', $slugs)->whereNumber('id')->name('r.edit');
        Route::put('{slug}/{id}', [ResourceController::class, 'update'])->whereIn('slug', $slugs)->whereNumber('id')->name('r.update');
        Route::delete('{slug}/{id}', [ResourceController::class, 'destroy'])->whereIn('slug', $slugs)->whereNumber('id')->name('r.destroy');
    });
});

// The partner and customer portal, at the portal address itself (portal.hibra.org).
Route::name('portal.')->middleware('portal.open')->group(function () {
    Route::get('sign-in', [\App\Http\Controllers\Portal\AuthController::class, 'show'])->name('login');
    Route::post('sign-in', [\App\Http\Controllers\Portal\AuthController::class, 'login'])->middleware('throttle:20,1');
    Route::get('code', [\App\Http\Controllers\Portal\AuthController::class, 'code'])->name('code');
    Route::post('code', [\App\Http\Controllers\Portal\AuthController::class, 'verify'])->middleware('throttle:20,1');
    Route::get('code/set-up', [\App\Http\Controllers\Portal\AuthController::class, 'setup'])->name('code.setup');
    Route::post('code/set-up', [\App\Http\Controllers\Portal\AuthController::class, 'confirm'])->middleware('throttle:20,1');

    // A firewall registered by phone: its screen shows a QR code of this address. And the link
    // in the letter that confirms an owner's address.
    Route::controller(\App\Http\Controllers\Portal\FirewallController::class)->group(function () {
        Route::get('r/{id}/{word}', 'show')->where(['id' => '[a-f0-9]{24}', 'word' => '[A-Z2-7]{16}'])->middleware('throttle:60,1')->name('phone');
        Route::post('r/{id}/{word}', 'register')->where(['id' => '[a-f0-9]{24}', 'word' => '[A-Z2-7]{16}'])->middleware('throttle:register');
        Route::get('confirm-firewall/{token}', 'letter')->where('token', '[A-Za-z0-9]{48}')->middleware('throttle:60,1')->name('letter');
        Route::post('confirm-firewall/{token}', 'confirm')->where('token', '[A-Za-z0-9]{48}')->middleware('throttle:20,1');
    });

    // Registering and setting a password, each with a code sent by e-mail.
    Route::controller(\App\Http\Controllers\Portal\RegisterController::class)->group(function () {
        Route::get('register', 'show')->name('register');
        Route::post('register', 'start')->middleware('throttle:register');
        Route::get('password', 'passwordShow')->name('password');
        Route::post('password', 'passwordStart')->middleware('throttle:register');
        Route::get('confirm', 'code')->name('confirm');
        Route::post('confirm', 'confirm')->middleware('throttle:register-code');
    });

    Route::middleware('portal')->controller(\App\Http\Controllers\Portal\PortalController::class)->group(function () {
        Route::post('sign-out', [\App\Http\Controllers\Portal\AuthController::class, 'logout'])->name('logout');
        Route::get('/', 'overview')->name('overview');
        Route::get('customers', 'customers')->name('customers');
        Route::post('customers', 'storeCustomer')->middleware('throttle:30,1');
        Route::get('firewalls', 'firewallsPage')->name('firewalls');
        Route::get('licences', 'licencesPage')->name('licences');
        Route::post('licences', 'makeKeys')->middleware('throttle:10,1');
        Route::post('licences/new-key', 'newKey')->middleware('throttle:10,1')->name('licences.new');
        Route::post('licences/add', 'addLicence')->middleware('throttle:10,1')->name('licences.add');
        Route::post('licences/{licence}/renew', 'renew')->name('licences.renew')->middleware('throttle:20,1');
        Route::get('plugins', 'plugins')->name('plugins');
        Route::post('plugins', 'turnOnPlugin')->middleware('throttle:20,1');
        Route::get('kit', 'kit')->name('kit');
        Route::get('kit/{asset}', 'kitDownload')->name('kit.download');
        Route::get('downloads', 'downloads')->name('downloads');
        Route::get('downloads/{release}', 'download')->middleware('throttle:30,1')->name('download');
        Route::get('account', 'account')->name('account');
        Route::post('account/password', 'password')->middleware('throttle:10,1')->name('account.password');
        Route::post('account/logo', 'sendLogo')->middleware('throttle:10,1')->name('account.logo');
        Route::get('account/logo/{which}', 'showLogo')->whereIn('which', ['shown', 'new'])->name('account.logo.show');
    });
});
