<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Role;
use App\Support\Audit;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;

// System > Roles Management: roles across, areas down, V C E D in each cell.
class RoleController extends Controller
{
    public function index()
    {
        return view('admin.system.roles', [
            'roles' => Role::withCount('users')->orderBy('id')->get(),
            'areas' => config('admin.areas'),
        ]);
    }

    public function update(Request $request)
    {
        $areas = array_keys(Arr::collapse(config('admin.areas')));
        $grid = (array) $request->input('p', []);
        $changed = [];
        foreach (Role::where('locked', false)->get() as $role) {
            if (empty($grid[$role->id]['_seen'])) {
                continue;   // only roles that were on the page
            }
            $new = [];
            foreach ($areas as $area) {
                $letters = '';
                foreach (['V', 'C', 'E', 'D'] as $l) {
                    if (! empty($grid[$role->id][$area][$l])) {
                        $letters .= $l;
                    }
                }
                // Creating, editing or deleting needs seeing.
                if ($letters !== '' && ! str_contains($letters, 'V')) {
                    $letters = 'V'.$letters;
                }
                if ($letters !== '') {
                    $new[$area] = $letters;
                }
            }
            if ($new != ($role->permissions ?? [])) {
                $diff = [];
                foreach ($areas as $a) {
                    if (($new[$a] ?? '') !== (($role->permissions ?? [])[$a] ?? '')) {
                        $diff[] = $a.' '.(($role->permissions ?? [])[$a] ?? '-').' → '.($new[$a] ?? '-');
                    }
                }
                $role->permissions = $new;
                $role->save();
                $changed[] = $role->name;
                Audit::record('Changed', 'system.roles', 'Role '.$role->name.': '.implode('; ', $diff));
            }
        }

        return back()->with('ok', $changed ? 'Saved: '.implode(', ', $changed).'.' : 'Nothing was changed.');
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'name' => 'required|string|max:60|unique:roles,name',
            'description' => 'nullable|string|max:200',
            'copy' => 'nullable|exists:roles,id',
        ]);
        $from = isset($data['copy']) ? Role::find($data['copy']) : null;
        $perms = $from ? ($from->locked ? array_map(fn () => 'VCED', Arr::collapse(config('admin.areas'))) : $from->permissions) : [];
        $role = Role::create(['name' => $data['name'], 'description' => $data['description'] ?? null, 'locked' => false, 'permissions' => $perms]);
        Audit::record('Created', 'system.roles', 'Role '.$role->name.($from ? ' (copy of '.$from->name.')' : ''));

        return back()->with('ok', 'Role '.$role->name.' added.');
    }

    public function destroy(Role $role)
    {
        abort_if($role->locked, 403);
        if ($role->users()->exists()) {
            return back()->with('err', 'Move the people in '.$role->name.' to another role first.');
        }
        Audit::record('Deleted', 'system.roles', 'Role '.$role->name);
        $role->delete();

        return back()->with('ok', 'Deleted.');
    }
}
