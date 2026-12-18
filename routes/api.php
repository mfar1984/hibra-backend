<?php

use App\Http\Controllers\Api\PartnerApplicationController;
use Illuminate\Support\Facades\Route;

// Called by the public website and, later, by the firewalls. Every call carries an API key.
Route::prefix('v1')->middleware(['api.key', 'throttle:30,1'])->group(function () {
    Route::post('partner-applications', [PartnerApplicationController::class, 'store']);
});
