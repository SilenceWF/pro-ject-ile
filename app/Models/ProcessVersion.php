<?php

namespace App\Models;

use App\Processes\Definition;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProcessVersion extends Model
{
    public $timestamps = false;

    protected $guarded = ['id'];

    protected $casts = ['definition' => 'array', 'created_at' => 'datetime'];

    private ?Definition $parsed = null;

    public function process(): BelongsTo
    {
        return $this->belongsTo(Process::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function definition(): Definition
    {
        return $this->parsed ??= new Definition($this->definition);
    }
}
