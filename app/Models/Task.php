<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;

class Task extends Model
{
    public const PRIORITIES = ['low', 'normal', 'high', 'urgent'];

    protected $guarded = ['id'];

    protected $casts = [
        'start_date' => 'date',
        'due_date' => 'date',
        'completed_at' => 'datetime',
        'estimate_hours' => 'decimal:2',
    ];

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(Task::class, 'parent_id');
    }

    public function subtasks(): HasMany
    {
        return $this->hasMany(Task::class, 'parent_id')->orderBy('position')->orderBy('id');
    }

    public function status(): BelongsTo
    {
        return $this->belongsTo(TaskStatus::class, 'status_id');
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assignee_id');
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** Tasks that must finish before this one starts. */
    public function dependencies(): BelongsToMany
    {
        return $this->belongsToMany(Task::class, 'task_dependencies', 'task_id', 'depends_on_id')->withTimestamps();
    }

    public function checklist(): HasMany
    {
        return $this->hasMany(ChecklistItem::class)->orderBy('position')->orderBy('id');
    }

    public function comments(): MorphMany
    {
        return $this->morphMany(Comment::class, 'commentable')->oldest();
    }

    public function attachments(): MorphMany
    {
        return $this->morphMany(Attachment::class, 'attachable')->latest();
    }

    public function timeEntries(): HasMany
    {
        return $this->hasMany(TimeEntry::class);
    }

    public function activities(): HasMany
    {
        return $this->hasMany(Activity::class)->latest('created_at')->latest('id');
    }

    public function code(): string
    {
        return $this->project->key.'-'.$this->number;
    }

    public function isDone(): bool
    {
        return $this->status?->category === 'done';
    }

    public function isOverdue(): bool
    {
        return $this->due_date !== null && ! $this->isDone() && $this->due_date->lt(today_local());
    }

    public function scopeOpen(Builder $q): Builder
    {
        return $q->whereHas('status', fn (Builder $s) => $s->where('category', '!=', 'done'));
    }

    public function scopeOverdue(Builder $q): Builder
    {
        return $q->open()->whereNotNull('due_date')->whereDate('due_date', '<', today_local());
    }

    /** Assigned to the user, or to one of their departments. */
    public function scopeForUser(Builder $q, User $user): Builder
    {
        $departments = $user->departmentIds();

        return $q->where(fn (Builder $q) => $q->where('assignee_id', $user->id)
            ->orWhere(fn (Builder $q) => $q->whereNull('assignee_id')->whereIn('department_id', $departments ?: [0])));
    }

    /** Tasks of a project the user may see (in requests, departments see only their own). */
    public function scopeVisibleIn(Builder $q, Project $project, User $user): Builder
    {
        if (! $project->restrictsTasksFor($user)) {
            return $q;
        }
        $departments = $user->departmentIds();

        return $q->where(fn (Builder $q) => $q->where('assignee_id', $user->id)
            ->orWhere('created_by', $user->id)
            ->orWhereIn('department_id', $departments ?: [0]));
    }

    public function visibleTo(User $user): bool
    {
        $project = $this->project;
        if (! $project->roleFor($user)) {
            return false;
        }
        if (! $project->restrictsTasksFor($user)) {
            return true;
        }

        return $this->assignee_id === $user->id || $this->created_by === $user->id
            || ($this->department_id && in_array($this->department_id, $user->departmentIds(), true));
    }

    public function isAssignedTo(User $user): bool
    {
        return $this->assignee_id === $user->id
            || ($this->assignee_id === null && $this->department_id && in_array($this->department_id, $user->departmentIds(), true));
    }

    /** Editors change anything; the person (or department) a task is assigned to can update it too. */
    public function canUpdate(User $user): bool
    {
        if ($user->hasRole('auditor') || $this->project->isArchived()) {
            return false;
        }

        if ($this->project->isRequest() && in_array($this->project->request_status, ['rejected', 'done'], true)) {
            return false;
        }

        return ($this->project->canEdit($user) && $this->visibleTo($user)) || ($this->project->roleFor($user) && $this->isAssignedTo($user));
    }
}
