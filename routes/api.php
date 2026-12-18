<?php

use App\Http\Controllers\Api\PartnerApplicationController;
use Illuminate\Support\Facades\Route;

// Called by the public website and, later, by the firewalls. Every call carries an API key.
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
});
