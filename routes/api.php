<?php

use App\Http\Controllers\Api\PartnerApplicationController;
use Illuminate\Support\Facades\Route;

// Firewalls activate with their licence key, without an API key of their own.
Route::post('v1/activate', [\App\Http\Controllers\Api\ActivationController::class, 'store'])->middleware('throttle:activate');

// A firewall registers itself: details and an e-mail address, then the code sent to it.
Route::post('v1/register', [\App\Http\Controllers\Api\RegistrationController::class, 'start'])->middleware('throttle:register');
Route::post('v1/register/now', [\App\Http\Controllers\Api\RegistrationController::class, 'now'])->middleware('throttle:register');
Route::post('v1/register/confirm', [\App\Http\Controllers\Api\RegistrationController::class, 'confirm'])->middleware('throttle:register-code');

// Firewalls whose admin chose to share send what their own WAF rules look for; the signed
// licence answer says which firewall speaks.
Route::post('v1/patterns', [\App\Http\Controllers\Api\PatternController::class, 'store'])->middleware('throttle:patterns');

// Firewalls whose admin agreed to share report the attacks they met from the internet.
Route::post('v1/threats', [\App\Http\Controllers\Api\ThreatController::class, 'store'])->middleware('throttle:threats');

// Site links: a firewall leaves a sealed package for another site of the same account to join
// its VPN with; the key is in the code the admin carries, never here.
Route::middleware('throttle:links')->prefix('v1/links')->group(function () {
    Route::post('/', [\App\Http\Controllers\Api\SiteLinkController::class, 'store']);
    Route::post('take', [\App\Http\Controllers\Api\SiteLinkController::class, 'take']);
    Route::post('answer', [\App\Http\Controllers\Api\SiteLinkController::class, 'answer']);
    Route::post('state', [\App\Http\Controllers\Api\SiteLinkController::class, 'state']);
    Route::post('forget', [\App\Http\Controllers\Api\SiteLinkController::class, 'forget']);
    // Site meshes: every firewall of a mesh leaves one sealed card and reads the others'.
    Route::post('mesh/card', [\App\Http\Controllers\Api\MeshController::class, 'card']);
    Route::post('mesh/cards', [\App\Http\Controllers\Api\MeshController::class, 'cardsOf']);
    Route::post('mesh/leave', [\App\Http\Controllers\Api\MeshController::class, 'leave']);
});

// The logos in the Partner Locator, loaded by visitors' browsers: only of listed partners.
Route::get('v1/partners/{partner}/logo', function (\App\Models\Partner $partner) {
    abort_unless($partner->status === 'active' && $partner->listed, 404);

    return \App\Http\Controllers\Admin\ActionController::png($partner->logo_path)->header('Cache-Control', 'public, max-age=86400')
        ->header('Cross-Origin-Resource-Policy', 'cross-origin');
})->middleware('throttle:240,1');

// Called by the public website. Every call carries an API key.
Route::prefix('v1')->middleware('api.key')->group(function () {
    Route::post('partner-applications', [PartnerApplicationController::class, 'store']);
    // The Partner Program page on hibra.org shows what each level needs and gives.
    Route::get('partner-levels', function () {
        return response()->json(['levels' => collect(\App\Support\PartnerLevels::rules())
            ->filter(fn ($r, $l) => $l === 'registered' || \App\Support\PartnerLevels::inUse($r))
            ->map(fn ($r, $l) => [
                'level' => $l, 'name' => \App\Support\PartnerLevels::NAMES[$l],
                'needs' => ['licences_in_12_months' => $r['licences'], 'trained_staff' => $r['staff'], 'own_support' => $r['support']],
                'benefits' => array_values(array_filter(array_map('trim', preg_split('/\r?\n/', $r['benefits'])))),
            ])->values()]);
    });
    // The threat map on hibra.org: attacks that firewalls whose admin agreed reported.
    Route::get('threat-map', [\App\Http\Controllers\Api\ThreatController::class, 'map']);
    // The Partner Locator on hibra.org: active partners the admin listed (Partners > In locator).
    Route::get('partners', function () {
        $order = array_flip(array_reverse(\App\Support\PartnerLevels::ORDER));

        return response()->json(['partners' => \App\Models\Partner::where('status', 'active')->where('listed', true)->get()
            ->sortBy([fn ($a, $b) => ($order[$a->tier] ?? 9) <=> ($order[$b->tier] ?? 9), fn ($a, $b) => strcasecmp($a->name, $b->name)])
            ->map(fn ($p) => [
                'name' => $p->name, 'level' => $p->tier, 'level_name' => \App\Support\PartnerLevels::NAMES[$p->tier] ?? ucfirst($p->tier),
                'country' => $p->country, 'state' => $p->state, 'city' => $p->city,
                'phone' => $p->phone, 'email' => $p->email, 'website' => $p->website,
                'id' => $p->id, 'logo' => $p->logoUrl(), 'lat' => $p->lat, 'lon' => $p->lon,
                'activities' => array_values($p->activities ?? []), 'sectors' => array_values($p->sectors ?? []),
            ])->values()]);
    });
});
