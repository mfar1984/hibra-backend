<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ApiKey;
use App\Models\AuditLog;
use App\Models\SecurityLog;
use App\Models\User;

class OverviewController extends Controller
{
    public function __invoke()
    {
        $since = now()->subDay();

        return view('admin.overview', [
            'counts' => User::selectRaw('kind, count(*) n')->groupBy('kind')->pluck('n', 'kind'),
            'failed' => SecurityLog::whereIn('event', ['sign_in_failed', 'code_failed', 'locked'])->where('created_at', '>=', $since)->count(),
            'signins' => SecurityLog::where('event', 'signed_in')->where('created_at', '>=', $since)->count(),
            'keys' => ApiKey::whereNull('revoked_at')->count(),
            'changes' => AuditLog::latest('id')->limit(8)->get(),
            'security' => SecurityLog::latest('id')->limit(8)->get(),
        ]);
    }
}
