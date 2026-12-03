<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class WikiPage extends Model
{
    use SoftDeletes;

    protected $guarded = ['id'];

    protected $casts = ['body' => 'array', 'position' => 'float', 'revision' => 'integer'];

    public function space(): BelongsTo
    {
        return $this->belongsTo(WikiSpace::class, 'space_id');
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id')->orderBy('position');
    }

    public function revisions(): HasMany
    {
        return $this->hasMany(WikiRevision::class, 'page_id')->orderByDesc('number');
    }

    public function comments(): MorphMany
    {
        return $this->morphMany(Comment::class, 'commentable')->oldest();
    }

    public function files(): HasMany
    {
        return $this->hasMany(WikiFile::class, 'page_id');
    }

    /** Pages that link here. */
    public function backlinks(): BelongsToMany
    {
        return $this->belongsToMany(self::class, 'wiki_links', 'to_page_id', 'from_page_id');
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    public function url(): string
    {
        return route('wiki.page', [$this->space, $this->slug]);
    }

    /** Ancestors, nearest last (for the breadcrumb). */
    public function ancestors(): array
    {
        $out = [];
        $p = $this->parent;
        while ($p && count($out) < 20) {
            array_unshift($out, $p);
            $p = $p->parent;
        }

        return $out;
    }
}
