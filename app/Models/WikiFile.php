<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

class WikiFile extends Model
{
    protected $guarded = ['id'];

    protected static function booted(): void
    {
        static::deleted(fn (self $f) => Storage::disk('local')->delete($f->path));
    }

    public function space(): BelongsTo
    {
        return $this->belongsTo(WikiSpace::class, 'space_id');
    }

    public function page(): BelongsTo
    {
        return $this->belongsTo(WikiPage::class, 'page_id')->withTrashed();
    }

    public function isImage(): bool
    {
        return in_array($this->mime, ['image/png', 'image/jpeg', 'image/gif', 'image/webp'], true);
    }

    public function url(): string
    {
        return route('wiki.file', $this);
    }
}
