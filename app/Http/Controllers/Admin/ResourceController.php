<?php

namespace App\Http\Controllers\Admin;

use App\Admin\Resources;
use App\Admin\Sorter;
use App\Http\Controllers\Controller;
use App\Models\Advisory;
use App\Support\Audit;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

// The list, add, edit and delete pages of every resource in App\Admin\Resources.
class ResourceController extends Controller
{
    public function index(Request $request, string $slug)
    {
        $r = Resources::get($slug);
        $this->can($request, $r, 'V');

        $q = $this->query($r);
        if (($s = trim((string) $request->query('q'))) !== '' && $r['search']) {
            $q->where(function (Builder $w) use ($r, $s) {
                foreach ($r['search'] as $col) {
                    $w->orWhere($col, 'like', '%'.str_replace(['%', '_'], ['\%', '\_'], $s).'%');
                }
            });
        }
        foreach ($r['filters'] as $col => $f) {
            $v = $request->query($col);
            if ($v === null || $v === '' || ! isset($f['options'][$v])) {
                continue;
            }
            if ($slug === 'firewalls' && $col === 'state') {
                match ($v) {
                    'online' => $q->where('last_seen_at', '>=', now()->subMinutes(15)),
                    'offline' => $q->where(fn ($w) => $w->whereNull('last_seen_at')->orWhere('last_seen_at', '<', now()->subMinutes(15))),
                    'trial' => $q->onTrial()->where('trial_ends_at', '>', now()),
                    'licensed' => $q->whereHas('licence', fn ($l) => $l->where(fn ($l) => $l->whereNull('registered_at')->orWhereNotNull('starts_on')->orWhere('months', '>', 0))),
                    'quiet' => $q->whereNull('private_since')->whereBetween('last_seen_at', [now()->subDays(30), now()->subDays(7)]),
                    'gone' => $q->whereNull('private_since')->where('last_seen_at', '<', now()->subDays(30)),
                    'private' => $q->whereNotNull('private_since'),
                    'copy' => $q->whereNotNull('copy_suspected_at'),
                };
            } elseif ($slug === 'licences' && $col === 'status' && $v === 'ending') {
                $q->where('status', 'active')->whereBetween('ends_on', [now()->startOfDay(), now()->addDays(30)]);
            } else {
                $q->where($col, $v);
            }
        }
        [$col, $dir] = $r['order'] ?? ['id', 'desc'];
        $keys = Sorter::resourceKeys($r);
        $sort = Sorter::read($request, $keys, isset($keys[$col]) ? $col : '', $dir);
        $sort['key'] !== '' ? Sorter::applyResource($q, $keys, $sort) : $q->orderBy($col, $dir);

        return view('admin.resource.index', [
            'r' => $r,
            'sort' => $sort,
            'rows' => $q->orderByDesc($q->getModel()->getTable().'.id')->paginate((int) \App\Models\Setting::get('site.per_page', 25))->withQueryString(),
            'tabs' => $this->tabs($r),
        ]);
    }

    public function create(Request $request, string $slug)
    {
        $r = Resources::get($slug);
        $this->can($request, $r, 'C');
        abort_if($r['noadd'], 404);
        $row = new $r['model'];
        foreach ($r['fields'] as $k => $f) {
            if (array_key_exists('default', $f)) {
                $row->{$k} = $f['default'] === 'next-advisory' ? $this->nextAdvisory() : $f['default'];
            }
        }

        return view('admin.resource.form', ['r' => $r, 'row' => $row, 'options' => $this->options($r)]);
    }

    public function store(Request $request, string $slug)
    {
        $r = Resources::get($slug);
        $this->can($request, $r, 'C');
        abort_if($r['noadd'], 404);
        $row = new $r['model'];
        $this->fill($request, $r, $row);
        if ($slug === 'coins') {
            return $this->storeCoins($request, $row);
        }
        if ($slug === 'licences') {
            $row->key = \App\Models\Licence::newKey();
        }
        $row->save();
        Audit::record('Created', $r['area'], ucfirst($r['single']).' '.$this->label($row));

        return redirect()->route('admin.r.index', $slug)->with('ok', ucfirst($r['single']).' added.');
    }

    // Coins go through Plugins::coins, which keeps a balance from falling below nothing.
    private function storeCoins(Request $request, \App\Models\CoinEntry $row)
    {
        try {
            \App\Support\Plugins::coins($row->partner, (int) $row->amount, $row->reference, $request->user()->id);
        } catch (\DomainException $e) {
            return back()->withInput()->withErrors(['amount' => $e->getMessage()]);
        }
        Audit::record($row->amount > 0 ? 'Added' : 'Took back', 'plugins.coins', abs($row->amount).' coins, partner '.$row->partner->name.($row->reference ? ' ('.$row->reference.')' : ''));

        return redirect()->route('admin.r.index', 'coins')->with('ok', $row->partner->name.' now has '.number_format(\App\Models\CoinEntry::balance($row->partner_id)).' coins.');
    }

    public function edit(Request $request, string $slug, int $id)
    {
        $r = Resources::get($slug);
        $this->can($request, $r, 'V');
        abort_if($r['readonly'] || $r['addonly'], 404);

        return view('admin.resource.form', ['r' => $r, 'row' => $r['model']::findOrFail($id), 'options' => $this->options($r)]);
    }

    public function update(Request $request, string $slug, int $id)
    {
        $r = Resources::get($slug);
        $this->can($request, $r, 'E');
        abort_if($r['addonly'], 404);
        $row = $r['model']::findOrFail($id);
        $this->fill($request, $r, $row);
        $dirty = array_keys($row->getDirty());
        $row->save();
        if ($dirty) {
            $names = array_map(fn ($k) => $r['fields'][$k]['label'] ?? ($k === 'file_path' ? 'File' : str_replace('_', ' ', $k)), $dirty);
            Audit::record('Edited', $r['area'], ucfirst($r['single']).' '.$this->label($row).': '.implode(', ', array_unique(array_filter($names, fn ($n) => ! in_array($n, ['file name', 'size bytes', 'sharing since', 'published at'], true)))));
        }

        return redirect()->route('admin.r.index', $slug)->with('ok', $dirty ? 'Saved.' : 'Nothing was changed.');
    }

    public function destroy(Request $request, string $slug, int $id)
    {
        $r = Resources::get($slug);
        $this->can($request, $r, 'D');
        abort_if($r['readonly'] || $r['addonly'], 404);
        $row = $r['model']::findOrFail($id);
        if (! empty($row->file_path)) {
            Storage::disk('local')->delete($row->file_path);
        }
        Audit::record('Deleted', $r['area'], ucfirst($r['single']).' '.$this->label($row));
        $row->delete();

        return redirect()->route('admin.r.index', $slug)->with('ok', 'Deleted.');
    }

    public static function label(Model $row): string
    {
        foreach (['name', 'hostname', 'title', 'company', 'key', 'version', 'code', 'uid'] as $k) {
            if (! empty($row->{$k})) {
                return (string) $row->{$k};
            }
        }

        return '#'.$row->getKey();
    }

    private function query(array $r): Builder
    {
        $q = $r['model']::query()->with($r['with'])->withCount($r['counts']);

        return match ($r['scope'] ?? null) {
            'trials' => $q->onTrial(),
            'sharing' => $q->where('sharing', true),
            default => $q,
        };
    }

    private function fill(Request $request, array $r, Model $row): void
    {
        abort_if($r['readonly'], 404);
        $rules = [];
        foreach ($r['fields'] as $k => $f) {
            $rule = $f['rules'] ?? 'nullable';
            if (is_string($rule)) {
                $rule = explode('|', $rule);
            }
            $rule = array_map(fn ($x) => is_string($x) ? str_replace('{id}', (string) ($row->getKey() ?? 'NULL'), $x) : $x, $rule);
            $type = $f['type'] ?? 'text';
            if ($type === 'belongs') {
                $rule[] = 'nullable';
                $rule[] = 'exists:'.(new $f['model'])->getTable().',id';
            } elseif ($type === 'select') {
                $rule[] = 'in:'.implode(',', array_keys($f['options']));
            } elseif ($type === 'country') {
                // A name saved before the list came in may stay; any new one must come from the list.
                $rule[] = \Illuminate\Validation\Rule::in(array_filter([...config('countries'), $row->exists ? $row->getOriginal($k) : null]));
            } elseif ($type === 'bool') {
                $rule = ['nullable', 'boolean'];
            } elseif ($type === 'file') {
                array_unshift($rule, $row->exists ? 'nullable' : 'required');
            } elseif ($type === 'ticks') {
                $rules[$k.'.*'] = [\Illuminate\Validation\Rule::in(array_keys($f['options']))];
                $rule = ['nullable', 'array'];
            }
            $rules[$k] = $rule;
        }
        $data = $request->validate($rules);

        foreach ($r['fields'] as $k => $f) {
            $type = $f['type'] ?? 'text';
            if ($type === 'logo') {
                if ($file = $request->file($k)) {
                    $row->useLogo(\App\Models\Partner::storeLogo($file));
                }

                continue;
            }
            if ($type === 'ticks') {
                $row->{$k} = array_values($data[$k] ?? []) ?: null;

                continue;
            }
            if ($type === 'file') {
                if ($file = $request->file($k)) {
                    if ($row->file_path) {
                        Storage::disk('local')->delete($row->file_path);
                    }
                    $row->file_path = $file->store('kit', 'local');
                    $row->file_name = mb_substr($file->getClientOriginalName(), 0, 200);
                    $row->size_bytes = $file->getSize();
                }

                continue;
            }
            $v = $type === 'bool' ? $request->boolean($k) : ($data[$k] ?? null);
            if ($k === 'sha256' && $v) {
                $v = strtolower($v);
            }
            $row->{$k} = $v === '' ? null : $v;
        }

        // Timestamps that follow from a choice.
        if ($r['slug'] === 'firewalls' && $row->isDirty('sharing')) {
            $row->sharing_since = $row->sharing ? now() : null;
        }
        if ($r['slug'] === 'advisories' && $row->isDirty('status')) {
            $row->published_at = $row->status === 'published' ? now() : null;
        }
    }

    private function options(array $r): array
    {
        $out = [];
        foreach ($r['fields'] as $k => $f) {
            if (($f['type'] ?? '') === 'belongs') {
                $show = $f['show'] ?? 'name';
                $out[$k] = $f['model']::query()->orderBy($show)->limit(2000)->get(['id', $show, ...($show === 'hostname' ? ['uid'] : [])])
                    ->mapWithKeys(fn ($m) => [$m->id => $m->{$show} ?: ($m->uid ?? '#'.$m->id)])->all();
            }
        }

        return $out;
    }

    private function tabs(array $r): array
    {
        $out = [];
        foreach ($r['tabs'] ?? [] as $s) {
            $out[$s] = ['title' => Resources::all()[$s]['tab'], 'href' => route('admin.r.index', $s)];
        }

        return $out;
    }

    private function nextAdvisory(): string
    {
        $year = now()->year;
        $last = Advisory::where('code', 'like', "HSA-$year-%")->orderByDesc('code')->value('code');

        return sprintf('HSA-%d-%03d', $year, $last ? ((int) substr($last, 9)) + 1 : 1);
    }

    private function can(Request $request, array $r, string $letter): void
    {
        abort_unless($request->user()->allows($r['area'], $letter), 403);
    }
}
