<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Licence extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array { return ['starts_on' => 'date', 'ends_on' => 'date']; }

    public function organisation() { return $this->belongsTo(Organisation::class); }

    public function partner() { return $this->belongsTo(Partner::class); }

    public function firewall() { return $this->hasOne(Firewall::class); }

    // HBR-XXXX-XXXX-XXXX-XXXX, without letters that read like digits.
    public static function newKey(): string
    {
        $abc = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
        do {
            $k = 'HBR';
            for ($g = 0; $g < 4; $g++) {
                $k .= '-';
                for ($i = 0; $i < 4; $i++) {
                    $k .= $abc[random_int(0, 31)];
                }
            }
        } while (static::where('key', $k)->exists());

        return $k;
    }
}
