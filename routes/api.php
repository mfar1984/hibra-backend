<?php

use App\Http\Controllers\Api\PartnerApplicationController;
use Illuminate\Support\Facades\Route;

// Firewalls activate with their licence key, without an API key of their own.
Route::post('v1/activate', [\App\Http\Controllers\Api\ActivationController::class, 'store'])->middleware('throttle:activate');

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
    // The Partner Locator on hibra.org: active partners the admin listed (Partners > In locator).
    Route::get('partners', function () {
        $order = array_flip(array_reverse(\App\Support\PartnerLevels::ORDER));

        return response()->json(['partners' => \App\Models\Partner::where('status', 'active')->where('listed', true)->get()
            ->sortBy([fn ($a, $b) => ($order[$a->tier] ?? 9) <=> ($order[$b->tier] ?? 9), fn ($a, $b) => strcasecmp($a->name, $b->name)])
            ->map(fn ($p) => [
                'name' => $p->name, 'level' => $p->tier, 'level_name' => \App\Support\PartnerLevels::NAMES[$p->tier] ?? ucfirst($p->tier),
                'country' => $p->country, 'state' => $p->state, 'city' => $p->city,
                'phone' => $p->phone, 'email' => $p->email, 'website' => $p->website,
            ])->values()]);
    });
});
