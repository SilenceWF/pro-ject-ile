<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Facades\Storage;

/** A file kept on the server's private disk. It is only ever served after a permission check. */
class Attachment extends Model
{
    protected $guarded = ['id'];

    protected static function booted(): void
    {
        static::deleted(fn (Attachment $a) => Storage::disk('local')->delete($a->path));
    }

    public function attachable(): MorphTo
    {
        return $this->morphTo();
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function humanSize(): string
    {
        $size = (float) $this->size;
        foreach (['B', 'KB', 'MB', 'GB'] as $unit) {
            if ($size < 1024 || $unit === 'GB') {
                return ($unit === 'B' ? (int) $size : number_format($size, 1)).' '.$unit;
            }
            $size /= 1024;
        }

        return '';
    }

    public function isImage(): bool
    {
        return str_starts_with((string) $this->mime, 'image/') && $this->mime !== 'image/svg+xml';
    }
}
