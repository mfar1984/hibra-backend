<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Support\Audit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

// My account: name and password.
class ProfileController extends Controller
{
    public function show(Request $request)
    {
        return view('admin.profile', ['user' => $request->user()]);
    }

    public function password(Request $request)
    {
        $user = $request->user();
        $data = $request->validate([
            'current' => 'required|string',
            'password' => 'required|string|min:12|max:200|confirmed',
        ]);
        if (! Hash::check($data['current'], $user->password)) {
            throw ValidationException::withMessages(['current' => 'That is not your current password.']);
        }
        if (Hash::check($data['password'], $user->password)) {
            throw ValidationException::withMessages(['password' => 'Choose a password you have not used here.']);
        }
        $user->forceFill(['password' => $data['password'], 'must_change_password' => false])->save();
        Audit::security('password_changed', $user->email, $user->id);

        return redirect()->route('admin.overview')->with('ok', 'Your password is changed.');
    }
}
