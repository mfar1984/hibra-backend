<?php

namespace App\Http\Controllers\Admin;

use App\Admin\Sorter;
use App\Http\Controllers\Controller;
use App\Models\Role;
use App\Models\User;
use App\Support\Audit;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

// System > Account Management: one tab per kind of account.
class AccountController extends Controller
{
    public function index(Request $request)
    {
        $kinds = config('admin.kinds');
        $kind = $request->query('kind', 'administrator');
        abort_unless(isset($kinds[$kind]), 404);

        $team = in_array($kind, ['administrator', 'staff'], true);
        $sort = Sorter::read($request, $team
            ? ['name' => ['Name', 'text'], 'role_id' => ['Role', 'text'], 'two_factor_confirmed_at' => ['Code app', 'date'], 'last_login_at' => ['Last sign-in', 'date'], 'status' => ['Status', 'text']]
            : ['name' => ['Name', 'text'], 'organisation' => ['Organisation', 'text'], 'phone' => ['Phone', 'text'], 'last_login_at' => ['Last sign-in', 'date'], 'status' => ['Status', 'text']], 'name', 'asc');
        $q = User::with('role')->where('kind', $kind);
        if ($s = addcslashes(trim((string) $request->query('q')), '%_\\')) {
            $q->where(fn ($w) => $w->where('name', 'like', "%$s%")->orWhere('email', 'like', "%$s%")->orWhere('organisation', 'like', "%$s%"));
        }
        if ($r = $request->query('role')) {
            $q->where('role_id', $r);
        }
        if ($st = $request->query('status')) {
            $q->where('status', $st);
        }

        return view('admin.accounts.index', [
            'kinds' => $kinds,
            'kind' => $kind,
            'counts' => User::selectRaw('kind, count(*) n')->groupBy('kind')->pluck('n', 'kind'),
            'sort' => $sort,
            'users' => $q->orderBy($sort['key'], $sort['dir'])->orderBy('id')->paginate((int) \App\Models\Setting::get('site.per_page', 25))->withQueryString(),
            'roles' => Role::orderBy('id')->get(),
        ]);
    }

    public function create(Request $request)
    {
        $kind = $request->query('kind', 'staff');
        abort_unless(isset(config('admin.kinds')[$kind]), 404);

        return view('admin.accounts.form', ['user' => new User(['kind' => $kind, 'status' => 'active']), 'roles' => $this->rolesFor($request->user())]);
    }

    public function store(Request $request)
    {
        $data = $this->validated($request);
        $user = User::create($data + ['must_change_password' => true]);
        Audit::record('Created', 'system.accounts', config('admin.kinds')[$user->kind].' account '.$user->name.' <'.$user->email.'>');

        return redirect()->route('admin.accounts', ['kind' => $user->kind])->with('ok', $user->name.' can now sign in. They choose their own password at first sign-in.');
    }

    public function edit(Request $request, User $user)
    {
        return view('admin.accounts.form', ['user' => $user, 'roles' => $this->rolesFor($request->user())]);
    }

    public function update(Request $request, User $user)
    {
        $this->guardSuper($request, $user);
        $data = $this->validated($request, $user);
        if (empty($data['password'])) {
            unset($data['password']);
        } else {
            $data['must_change_password'] = true;
        }
        if ($user->id === $request->user()->id) {
            unset($data['status'], $data['role_id'], $data['kind']);   // no one demotes or suspends themself
        }
        $user->fill($data);
        $changes = array_keys($user->getDirty());
        $user->save();
        if ($changes) {
            Audit::record('Edited', 'system.accounts', 'Account '.$user->name.': '.implode(', ', array_map(fn ($c) => str_replace('_', ' ', $c), $changes)));
        }

        return redirect()->route('admin.accounts', ['kind' => $user->kind])->with('ok', 'Saved.');
    }

    public function status(Request $request, User $user)
    {
        $this->guardSuper($request, $user);
        abort_if($user->id === $request->user()->id, 422, 'You cannot suspend yourself.');
        $user->status = $user->status === 'active' ? 'suspended' : 'active';
        $user->save();
        Audit::record($user->status === 'active' ? 'Activated' : 'Suspended', 'system.accounts', 'Account '.$user->name);

        return back()->with('ok', $user->name.' is now '.$user->status.'.');
    }

    public function resetCode(Request $request, User $user)
    {
        $this->guardSuper($request, $user);
        $user->forceFill(['two_factor_secret' => null, 'two_factor_confirmed_at' => null, 'two_factor_last_step' => null])->save();
        Audit::record('Reset', 'system.accounts', 'Authenticator app of '.$user->name);

        return back()->with('ok', $user->name.' sets up an authenticator app again at next sign-in.');
    }

    public function destroy(Request $request, User $user)
    {
        $this->guardSuper($request, $user);
        abort_if($user->id === $request->user()->id, 422, 'You cannot delete yourself.');
        if ($user->isSuperAdmin() && User::whereHas('role', fn ($r) => $r->where('locked', true))->count() <= 1) {
            return back()->with('err', 'The last Super Admin cannot be deleted.');
        }
        $kind = $user->kind;
        Audit::record('Deleted', 'system.accounts', config('admin.kinds')[$kind].' account '.$user->name.' <'.$user->email.'>');
        $user->delete();

        return redirect()->route('admin.accounts', ['kind' => $kind])->with('ok', 'Deleted.');
    }

    private function validated(Request $request, ?User $user = null): array
    {
        $data = $request->validate([
            'name' => 'required|string|max:120',
            'email' => ['required', 'email', 'max:250', Rule::unique('users', 'email')->ignore($user?->id)],
            'kind' => ['required', Rule::in(array_keys(config('admin.kinds')))],
            'role_id' => 'nullable|exists:roles,id',
            'status' => 'required|in:active,suspended',
            'phone' => 'nullable|string|max:40',
            'partner_id' => ['nullable', 'required_if:kind,partner', 'exists:partners,id'],
            'organisation_id' => ['nullable', 'required_if:kind,customer', 'exists:organisations,id'],
            'password' => [$user ? 'nullable' : 'required', 'string', \App\Support\Policy::password()],
        ]);
        $data['email'] = mb_strtolower($data['email']);
        $team = in_array($data['kind'], ['administrator', 'staff'], true);
        $data['role_id'] = $team ? ($data['role_id'] ?? null) : null;
        // A partner account belongs to one partner company, a customer account to one organisation;
        // the name is kept beside it for the account lists.
        $data['partner_id'] = $data['kind'] === 'partner' ? ($data['partner_id'] ?? null) : null;
        $data['organisation_id'] = $data['kind'] === 'customer' ? ($data['organisation_id'] ?? null) : null;
        $data['organisation'] = $data['partner_id'] ? \App\Models\Partner::find($data['partner_id'])?->name
            : ($data['organisation_id'] ? \App\Models\Organisation::find($data['organisation_id'])?->name : null);
        if ($team && ! $data['role_id']) {
            throw \Illuminate\Validation\ValidationException::withMessages(['role_id' => 'Choose a role.']);
        }
        // Only a Super Admin hands out the Super Admin role.
        if ($data['role_id'] && Role::find($data['role_id'])?->locked && ! $request->user()->isSuperAdmin()) {
            abort(403);
        }

        return $data;
    }

    private function guardSuper(Request $request, User $user): void
    {
        abort_if($user->isSuperAdmin() && ! $request->user()->isSuperAdmin(), 403);
    }

    private function rolesFor(User $me)
    {
        return Role::orderBy('id')->get()->filter(fn ($r) => ! $r->locked || $me->isSuperAdmin());
    }
}
