<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class WikiSpaceMember extends Model
{
    public const ROLES = ['editor', 'reader'];

    protected $guarded = ['id'];

    public function member(): User|Department|null
    {
        return $this->member_type === 'department' ? Department::find($this->member_id) : User::find($this->member_id);
    }
}
