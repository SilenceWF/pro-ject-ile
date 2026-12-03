<?php

namespace App\Models;

use App\Processes\Definition;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Support\Facades\DB;

class Project extends Model
{
    public const STATUSES = ['planned', 'active', 'on_hold', 'done', 'cancelled'];

    public const ROLES = ['lead', 'editor', 'viewer'];

    /** Default task statuses created with every project. */
    public const DEFAULT_TASK_STATUSES = [
        ['key' => 'open', 'category' => 'todo', 'color' => '#94A3B8'],
        ['key' => 'doing', 'category' => 'doing', 'color' => '#F59E0B'],
        ['key' => 'blocked', 'category' => 'blocked', 'color' => '#DC2626'],
        ['key' => 'done', 'category' => 'done', 'color' => '#16A34A'],
    ];

    protected $guarded = ['id'];

    /** @var array<int, bool> */
    private array $coordinatorCache = [];

    public const REQUEST_STATUSES = ['new', 'active', 'info', 'rejected', 'done'];

    protected $casts = [
        'request_data' => 'array',
        'start_date' => 'date',
        'due_date' => 'date',
        'next_action_due' => 'date',
        'archived_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        static::created(function (Project $project) {
            foreach (self::DEFAULT_TASK_STATUSES as $i => $s) {
                $project->statuses()->create($s + ['position' => $i]);
            }
        });
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    public function processVersion(): BelongsTo
    {
        return $this->belongsTo(ProcessVersion::class);
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requester_id');
    }

    public function stageLog(): HasMany
    {
        return $this->hasMany(ProjectStage::class)->orderBy('entered_at')->orderBy('id');
    }

    /** The stages a request is in right now (several when branches run in parallel). */
    public function openStages(): HasMany
    {
        return $this->hasMany(ProjectStage::class)->whereNull('left_at');
    }

    /** "Costing, Packaging": the open stages by name, in definition order (or the main stage). */
    public function stageNames(): string
    {
        $def = $this->definition();
        if (! $def) {
            return '';
        }
        $keys = $this->openStages->pluck('stage_key')->all() ?: [$this->stage_key];
        $order = array_flip(array_column($def->stages(), 'key'));
        usort($keys, fn ($a, $b) => ($order[$a] ?? 999) <=> ($order[$b] ?? 999));

        return collect($keys)->map(fn ($k) => loc($def->stage($k)['name'] ?? null))->filter()->implode(', ');
    }

    /** A request made through a process (as opposed to a free project). */
    public function isRequest(): bool
    {
        return $this->process_version_id !== null;
    }

    public function definition(): ?Definition
    {
        return $this->processVersion?->definition();
    }

    public function process(): ?Process
    {
        return $this->processVersion?->process;
    }

    /** Coordinators of the process this request belongs to. */
    public function isCoordinatedBy(User $user): bool
    {
        if (! $this->isRequest()) {
            return false;
        }

        return $this->coordinatorCache[$user->id] ??= DB::table('process_coordinators')
            ->where('process_id', $this->processVersion->process_id)->where('user_id', $user->id)->exists();
    }

    public function members(): HasMany
    {
        return $this->hasMany(ProjectMember::class);
    }

    public function statuses(): HasMany
    {
        return $this->hasMany(TaskStatus::class)->orderBy('position');
    }

    public function tasks(): HasMany
    {
        return $this->hasMany(Task::class);
    }

    public function timeEntries(): HasMany
    {
        return $this->hasMany(TimeEntry::class);
    }

    public function activities(): HasMany
    {
        return $this->hasMany(Activity::class)->latest('created_at')->latest('id');
    }

    public function comments(): MorphMany
    {
        return $this->morphMany(Comment::class, 'commentable')->oldest();
    }

    public function attachments(): MorphMany
    {
        return $this->morphMany(Attachment::class, 'attachable')->latest();
    }

    public function isArchived(): bool
    {
        return $this->archived_at !== null;
    }

    public function scopeActive(Builder $q): Builder
    {
        return $q->whereNull('archived_at');
    }

    /** Projects the user may open: everything for admins/auditors, else public ones and those they belong to. */
    public function scopeVisibleTo(Builder $q, User $user): Builder
    {
        if ($user->seesEverything()) {
            return $q;
        }
        $departments = $user->departmentIds();

        $coordinated = DB::table('process_versions')->join('process_coordinators', 'process_coordinators.process_id', '=', 'process_versions.process_id')
            ->where('process_coordinators.user_id', $user->id)->pluck('process_versions.id')->all();

        return $q->where(function (Builder $q) use ($user, $departments, $coordinated) {
            $q->where('visibility', 'public')
                ->orWhere('owner_id', $user->id)
                ->orWhere('requester_id', $user->id)
                ->orWhereIn('process_version_id', $coordinated ?: [0])
                ->orWhereHas('members', fn (Builder $m) => $m->where(fn (Builder $m) => $m
                    ->where(fn (Builder $m) => $m->where('member_type', 'user')->where('member_id', $user->id))
                    ->orWhere(fn (Builder $m) => $m->where('member_type', 'department')->whereIn('member_id', $departments ?: [0]))));
        });
    }

    /**
     * The user's role in this project (lead, editor, viewer) or null when they cannot see it.
     * A person can be a member directly and through departments; the strongest role wins.
     */
    public function roleFor(User $user): ?string
    {
        if ($user->isAdmin() || $this->owner_id === $user->id || $this->isCoordinatedBy($user)) {
            return 'lead';
        }
        $departments = $user->departmentIds();
        $roles = $this->members
            ->filter(fn (ProjectMember $m) => ($m->member_type === 'user' && $m->member_id === $user->id)
                || ($m->member_type === 'department' && in_array($m->member_id, $departments, true)))
            ->pluck('role')->all();

        foreach (self::ROLES as $role) {
            if (in_array($role, $roles, true)) {
                return $role;
            }
        }

        if ($user->hasRole('auditor') || $this->visibility === 'public') {
            return 'viewer';
        }

        // The person who made a request follows it, without seeing the team's internal work.
        return $this->requester_id === $user->id ? 'requester' : null;
    }

    /**
     * In a request, departments see only their own tasks (and the fields meant for them); leads,
     * coordinators, admins and auditors see everything.
     */
    public function restrictsTasksFor(User $user): bool
    {
        return $this->isRequest() && ! $user->seesEverything() && $this->roleFor($user) !== 'lead';
    }

    /** Department keys of this request's team that the user belongs to. */
    public function teamDepartmentKeysFor(User $user): array
    {
        $ids = array_intersect($this->members->where('member_type', 'department')->pluck('member_id')->all(), $user->departmentIds());

        return Department::whereIn('id', $ids ?: [0])->pluck('key')->all();
    }

    /** May the user see every answer of the request form? */
    public function seesAllRequestData(User $user): bool
    {
        return $user->seesEverything() || $this->roleFor($user) === 'lead' || $this->requester_id === $user->id;
    }

    public function canEdit(User $user): bool
    {
        return ! $user->hasRole('auditor') && in_array($this->roleFor($user), ['lead', 'editor'], true);
    }

    public function canManage(User $user): bool
    {
        return ! $user->hasRole('auditor') && $this->roleFor($user) === 'lead';
    }

    /** Users who belong to the project directly or through a department (for assignment pickers). */
    public function people()
    {
        $userIds = $this->members->where('member_type', 'user')->pluck('member_id');
        $departmentIds = $this->members->where('member_type', 'department')->pluck('member_id');

        return User::query()->where('is_active', true)
            ->where(fn ($q) => $q->whereIn('id', $userIds->push($this->owner_id)->filter()->all() ?: [0])
                ->orWhereHas('departments', fn ($d) => $d->whereIn('departments.id', $departmentIds->all() ?: [0])))
            ->orderBy('name')->get();
    }

    public function memberDepartments()
    {
        return Department::whereIn('id', $this->members->where('member_type', 'department')->pluck('member_id')->all() ?: [0])
            ->orderBy('sort_order')->get();
    }

    /** Next task number, safe against concurrent creation. */
    public function nextTaskNumber(): int
    {
        return (int) static::getConnection()->transaction(function () {
            $current = static::whereKey($this->id)->lockForUpdate()->value('task_seq');
            static::whereKey($this->id)->update(['task_seq' => $current + 1]);

            return $current + 1;
        });
    }

    public function progress(?User $user = null): array
    {
        $tasks = $this->tasks()->with('status')->whereNull('parent_id')->when($user, fn ($q) => $q->visibleIn($this, $user))->get();
        $done = $tasks->filter(fn (Task $t) => $t->isDone())->count();

        return ['done' => $done, 'total' => $tasks->count(), 'percent' => $tasks->count() ? (int) round($done * 100 / $tasks->count()) : 0];
    }
}
