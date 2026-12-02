<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TaskStatus extends Model
{
    public const CATEGORIES = ['todo', 'doing', 'blocked', 'done'];

    protected $guarded = ['id'];

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function label(): string
    {
        return $this->name ?: __('ui.status.'.($this->key ?? $this->category));
    }
}
