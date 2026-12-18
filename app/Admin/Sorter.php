<?php

namespace App\Admin;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;

// Sorting for every list: ?order=key.asc or key.desc, from a column heading or
// the Sort list. Only keys the page offers are accepted.
class Sorter
{
    // Values worked out from a row, and the column they sort by.
    private const COMPUTED = ['state' => 'last_seen_at', 'trial_left' => 'trial_ends_at', 'fqdn' => 'name', 'licence_state' => 'licence_id'];

    /**
     * @param  array<string, array{0:string,1:string}>  $keys  key => [label, kind] where kind is date, num or text
     * @return array{key:string, dir:string, keys:array}
     */
    public static function read(Request $request, array $keys, string $defKey, string $defDir = 'desc'): array
    {
        $o = (string) $request->query('order', '');
        $at = strrpos($o, '.');
        [$k, $d] = $at === false ? ['', ''] : [substr($o, 0, $at), substr($o, $at + 1)];
        if (! isset($keys[$k]) || ! in_array($d, ['asc', 'desc'], true)) {
            [$k, $d] = [$defKey, $defDir];
        }

        return ['key' => $k, 'dir' => $d, 'keys' => $keys];
    }

    // The sortable keys of a resource's columns, with what they sort by.
    public static function resourceKeys(array $r): array
    {
        $model = new $r['model'];
        $table = $model->getTable();
        $cols = Schema::getColumnListing($table);
        $out = [];
        foreach ($r['columns'] as $c) {
            [$key, $label] = $c;
            $kind = match ($c[2] ?? '') { 'date', 'datetime', 'ago' => 'date', 'count', 'bytes' => 'num', default => 'text' };
            if (in_array($key, $cols, true)) {
                $by = $key;
            } elseif (isset(self::COMPUTED[$key]) && in_array(self::COMPUTED[$key], $cols, true)) {
                $by = self::COMPUTED[$key];
                $kind = in_array($key, ['state', 'trial_left'], true) ? 'date' : $kind;
            } elseif (str_ends_with($key, '_count') && in_array(substr($key, 0, -6), $r['counts'], true)) {
                $by = $key;
            } elseif (substr_count($key, '.') === 1 && method_exists($model, explode('.', $key)[0]) && $model->{explode('.', $key)[0]}() instanceof BelongsTo) {
                $by = $key;
            } else {
                continue;
            }
            $out[$key] = [$label, $kind, $by];
        }

        return $out;
    }

    public static function applyResource(Builder $q, array $keys, array $s): void
    {
        $by = $keys[$s['key']][2] ?? null;
        if (! $by) {
            return;
        }
        if (str_contains($by, '.')) {
            [$rel, $field] = explode('.', $by);
            $model = $q->getModel();
            $r = $model->{$rel}();
            $related = $r->getRelated();
            $q->orderBy($related->newQuery()->select($field)
                ->whereColumn($related->getTable().'.'.$r->getOwnerKeyName(), $model->getTable().'.'.$r->getForeignKeyName())->limit(1), $s['dir']);
        } else {
            $q->orderBy(str_ends_with($by, '_count') ? $by : $q->getModel()->getTable().'.'.$by, $s['dir']);
        }
    }

    // Options for the Sort list: two per key, in words that fit the kind.
    public static function options(array $keys): array
    {
        $o = [];
        foreach ($keys as $k => $v) {
            [$label, $kind] = $v;
            if ($kind === 'text') {
                $o[$k.'.asc'] = "$label, A–Z";
                $o[$k.'.desc'] = "$label, Z–A";
            } else {
                [$first, $last] = $kind === 'date' ? ['newest first', 'oldest first'] : ['most first', 'fewest first'];
                $o[$k.'.desc'] = "$label, $first";
                $o[$k.'.asc'] = "$label, $last";
            }
        }

        return $o;
    }
}
