<?php

namespace App\Models;

use Illuminate\Contracts\Translation\HasLocalePreference;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable implements HasLocalePreference
{
    use HasFactory, Notifiable;

    /**
     * member: works on the projects they belong to and submits requests.
     * manager: also creates projects. auditor: reads everything, changes nothing (ISO evidence).
     * admin: everything, including settings.
     */
    public const ROLES = ['member', 'manager', 'auditor', 'admin'];

    public const THEMES = ['system', 'light', 'dark'];

    protected $guarded = ['id'];

    protected $hidden = ['password', 'remember_token'];

    protected function casts(): array
    {
        return [
            'password' => 'hashed',
            'is_active' => 'boolean',
            'last_login_at' => 'datetime',
            'deactivated_by_sync_at' => 'datetime',
        ];
    }

    public function departments(): BelongsToMany
    {
        return $this->belongsToMany(Department::class)->withPivot('is_lead')->withTimestamps()->orderBy('sort_order');
    }

    public function assignedTasks(): HasMany
    {
        return $this->hasMany(Task::class, 'assignee_id');
    }

    public function hasRole(string ...$roles): bool
    {
        return in_array($this->role, $roles, true);
    }

    public function isAdmin(): bool
    {
        return $this->role === 'admin';
    }

    /** Sees every project (admins and auditors). */
    public function seesEverything(): bool
    {
        return $this->hasRole('admin', 'auditor');
    }

    public function canCreateProjects(): bool
    {
        return $this->hasRole('admin', 'manager');
    }

    /** @return int[] */
    public function departmentIds(): array
    {
        return $this->relationLoaded('departments')
            ? $this->departments->pluck('id')->all()
            : $this->departments()->pluck('departments.id')->all();
    }

    public function initials(): string
    {
        $parts = preg_split('/\s+/u', trim($this->name)) ?: [];
        $first = mb_substr($parts[0] ?? '?', 0, 1);
        $last = count($parts) > 1 ? mb_substr(end($parts), 0, 1) : '';

        return mb_strtoupper($first.$last);
    }

    /** Emails are written in the language the person chose, else the company default. */
    public function preferredLocale(): string
    {
        return $this->locale ?: (string) setting('default_locale', config('app.locale'));
    }
}
