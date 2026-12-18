<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

class Partner extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['listed' => 'boolean', 'activities' => 'array', 'sectors' => 'array', 'lat' => 'float', 'lon' => 'float'];
    }

    public function organisations() { return $this->hasMany(Organisation::class); }

    // The rule for a partner logo: a PNG up to 2 MB, at least 64 pixels each way.
    public const LOGO_RULES = ['file', 'mimes:png', 'mimetypes:image/png', 'max:2048', 'dimensions:min_width=64,min_height=64,max_width=6000,max_height=6000'];

    public static function storeLogo(UploadedFile $file): string
    {
        return $file->store('partner-logos', 'local');
    }

    // The logo shown in the Partner Locator takes the place of the old one.
    public function useLogo(?string $path): void
    {
        if ($this->logo_path && $this->logo_path !== $path) {
            Storage::disk('local')->delete($this->logo_path);
        }
        $this->logo_path = $path;
    }

    // Where hibra.org loads the logo from; the end changes with the logo so browsers fetch the new one.
    public function logoUrl(): ?string
    {
        return $this->logo_path ? url('/api/v1/partners/'.$this->id.'/logo').'?v='.substr(sha1($this->logo_path), 0, 10) : null;
    }
}
