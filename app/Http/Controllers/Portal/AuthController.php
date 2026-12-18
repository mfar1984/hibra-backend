<?php

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\Admin\AuthController as Base;
use App\Models\User;
use Illuminate\Http\Request;

// Signing in to the partner and customer portal: the same steps as the admin (password,
// then a code from an authenticator app), for partner and customer accounts only.
class AuthController extends Base
{
    protected string $area = 'portal';

    protected function fits(User $user): bool
    {
        return $user->isPortal();
    }

    protected function addressOk(Request $request): bool
    {
        return true;
    }
}
