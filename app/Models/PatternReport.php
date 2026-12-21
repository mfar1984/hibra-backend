<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

// What one firewall's own WAF rule looks for, as its admin chose to send it.
class PatternReport extends Model
{
    public const TARGETS = ['method' => 'the method', 'path' => 'the path', 'uri' => 'the whole address', 'args' => 'the fields', 'names' => 'the names of the fields',
        'cookie' => 'the cookies', 'ua' => 'the program\'s name', 'hdr' => 'the headers', 'body' => 'the body', 'files' => 'the names of uploaded files'];

    public const MATCHES = ['contains' => 'contains', 'equals' => 'is exactly', 'starts' => 'starts with', 'ends' => 'ends with', 'regex' => 'matches the pattern'];

    public const STATUSES = ['new' => 'Waiting', 'studying' => 'Being studied', 'accepted' => 'In the rule pack', 'rejected' => 'Not used'];

    protected $guarded = ['id'];

    protected function casts(): array { return ['seen_on' => 'date']; }

    public function firewall() { return $this->belongsTo(Firewall::class); }

    // The same for every firewall that sends the same pattern, and the same as the firewall works out.
    public static function fingerprint(array $p): string
    {
        return hash('sha256', implode("\0", [strtoupper($p['method'] ?? ''), $p['path'] ?? '', $p['target'] ?? '', strtolower($p['param'] ?? ''), $p['match'] ?? '', $p['value'] ?? '', $p['action'] ?? '']));
    }

    // The pattern in words, as the firewall's own page says it.
    public function says(): string
    {
        $where = trim($this->method.' '.($this->path !== '' ? 'below '.$this->path : ''));
        $what = (string) $this->value !== ''
            ? (self::TARGETS[$this->target] ?? $this->target).($this->param !== '' ? ' "'.$this->param.'"' : '').' '.(self::MATCHES[$this->match] ?? $this->match).' "'.$this->value.'"'
            : 'every request';

        return ($this->action === 'note' ? 'Write down: ' : 'Refuse: ').($where !== '' ? $what.', '.$where : $what);
    }

    // As a line for the rule pack's author: the fields as the firewall holds them.
    public function asRule(): string
    {
        return json_encode(['method' => $this->method, 'path' => $this->path, 'target' => $this->target, 'param' => $this->param, 'match' => $this->match, 'value' => (string) $this->value, 'action' => $this->action],
            JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    // How many firewalls sent this same pattern.
    public function firewalls(): int
    {
        return (int) static::where('fingerprint', $this->fingerprint)->distinct()->count('firewall_id');
    }
}
