<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProjectMember extends Model
{
    protected $guarded = ['id'];

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function member(): User|Department|null
    {
        return $this->member_type === 'department'
            ? Department::find($this->member_id)
            : User::find($this->member_id);
    }
}
