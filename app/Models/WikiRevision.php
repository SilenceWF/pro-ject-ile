<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class WikiRevision extends Model
{
    public $timestamps = false;

    protected $guarded = ['id'];

    protected $casts = ['body' => 'array', 'created_at' => 'datetime'];

    public function page(): BelongsTo
    {
        return $this->belongsTo(WikiPage::class, 'page_id')->withTrashed();
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
