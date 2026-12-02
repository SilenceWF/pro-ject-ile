<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One line of a project's history, shown in the app. */
class Activity extends Model
{
    public $timestamps = false;

    protected $guarded = ['id'];

    protected $casts = ['data' => 'array', 'created_at' => 'datetime'];

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function task(): BelongsTo
    {
        return $this->belongsTo(Task::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** A readable sentence in the current language. */
    public function describe(): string
    {
        $data = $this->data ?? [];
        $params = [];
        foreach ($data as $k => $v) {
            if (is_scalar($v) || $v === null) {
                $params[$k] = (string) $v;
            }
        }

        return __('ui.activity.'.$this->action, $params);
    }
}
