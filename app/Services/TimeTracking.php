<?php

namespace App\Services;

use App\Models\Project;
use App\Models\Task;
use App\Models\TimeEntry;
use App\Models\User;
use App\Support\Duration;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Time worked on tasks: one running timer per person, manual entries and the weekly sheet.
 * People change their own entries until the lock date; after that only an admin can, and every
 * admin correction is written to the audit log.
 */
class TimeTracking
{
    public const MAX_DAY_MINUTES = 24 * 60;

    public static function enabled(): bool
    {
        return (bool) setting('time.enabled', true);
    }

    public function canLog(Task $task, User $user): bool
    {
        return self::enabled() && $task->canUpdate($user);
    }

    /** May $actor change or delete this entry? */
    public function canChange(TimeEntry $entry, User $actor): bool
    {
        return $actor->isAdmin() || ($entry->user_id === $actor->id && ! $entry->isLocked() && ! $actor->hasRole('auditor'));
    }

    /** Does the viewer see who logged what in this project (not only totals)? */
    public static function seesPeople(Project $project, User $viewer): bool
    {
        return $viewer->isAdmin() || $project->canManage($viewer);
    }

    public function running(User $user): ?TimeEntry
    {
        return TimeEntry::where('user_id', $user->id)->whereNull('minutes')->whereNotNull('started_at')->with('task')->first();
    }

    public function start(Task $task, User $user): TimeEntry
    {
        return DB::transaction(function () use ($task, $user) {
            User::whereKey($user->id)->lockForUpdate()->first();
            $this->stopRunning($user);

            return TimeEntry::create([
                'user_id' => $user->id, 'project_id' => $task->project_id, 'task_id' => $task->id, 'task_code' => $task->code(),
                'work_date' => today_local()->toDateString(), 'started_at' => now(), 'source' => 'timer',
            ]);
        });
    }

    /** Stop the running timer. Returns [entry, capped] or [null, false]. */
    public function stop(User $user): array
    {
        return DB::transaction(function () use ($user) {
            User::whereKey($user->id)->lockForUpdate()->first();

            return $this->stopRunning($user);
        });
    }

    private function stopRunning(User $user): array
    {
        $entry = TimeEntry::where('user_id', $user->id)->whereNull('minutes')->whereNotNull('started_at')->first();
        if (! $entry) {
            return [null, false];
        }
        $max = max(1, (int) setting('time.max_timer_hours', 12)) * 60;
        $minutes = max(1, (int) round($entry->started_at->diffInSeconds(now()) / 60));
        $capped = $minutes > $max;
        $entry->update(['minutes' => min($minutes, $max)]);

        return [$entry, $capped];
    }

    public function add(Task $task, User $user, string $date, int $minutes, ?string $note, User $actor, string $source = 'manual'): TimeEntry
    {
        $this->check($user, $date, $minutes, $actor);

        $entry = TimeEntry::create([
            'user_id' => $user->id, 'project_id' => $task->project_id, 'task_id' => $task->id, 'task_code' => $task->code(),
            'work_date' => $date, 'minutes' => $minutes, 'source' => $source, 'note' => $note,
        ]);
        $this->auditCorrection(null, $entry, $actor);

        return $entry;
    }

    public function update(TimeEntry $entry, string $date, int $minutes, ?string $note, User $actor): TimeEntry
    {
        $before = $entry->only(['work_date', 'minutes', 'note']);
        $locked = $entry->isLocked();
        $this->check($entry->user, $date, $minutes, $actor, $entry);
        $entry->update(['work_date' => $date, 'minutes' => $minutes, 'note' => $note]);
        $this->auditCorrection($before + ['locked' => $locked], $entry, $actor);

        return $entry;
    }

    public function delete(TimeEntry $entry, User $actor): void
    {
        $before = $entry->only(['work_date', 'minutes', 'note']) + ['locked' => $entry->isLocked()];
        $entry->delete();
        $this->auditCorrection($before, $entry, $actor, deleted: true);
    }

    /**
     * Weekly sheet: set the day total of a task. Only the sheet's own entry changes, so time
     * from the timer or added by hand is never silently rewritten.
     */
    public function setDayTotal(Task $task, User $user, string $date, int $minutes, User $actor): int
    {
        return DB::transaction(function () use ($task, $user, $date, $minutes, $actor) {
            $entries = TimeEntry::where('user_id', $user->id)->where('task_id', $task->id)->whereDate('work_date', $date)->done()->lockForUpdate()->get();
            $sheet = $entries->firstWhere('source', 'sheet');
            $others = $entries->where('source', '!=', 'sheet')->sum('minutes');
            if ($minutes < $others) {
                throw ValidationException::withMessages(['minutes' => __('ui.time.below_logged', ['time' => Duration::format($others)])]);
            }
            $rest = $minutes - $others;
            if ($rest === 0) {
                $sheet && $this->delete($sheet, $actor);
            } elseif ($sheet) {
                $this->update($sheet, $date, $rest, $sheet->note, $actor);
            } else {
                $this->add($task, $user, $date, $rest, null, $actor, 'sheet');
            }

            return $minutes;
        });
    }

    private function check(User $user, string $date, int $minutes, User $actor, ?TimeEntry $existing = null): void
    {
        $day = Carbon::parse($date);
        if ($minutes < 1 || $minutes > self::MAX_DAY_MINUTES) {
            throw ValidationException::withMessages(['duration' => __('ui.time.invalid_duration')]);
        }
        if ($day->toDateString() > today_local()->toDateString()) {
            throw ValidationException::withMessages(['date' => __('ui.time.future')]);
        }
        $locked = TimeEntry::isLockedDate($day) || ($existing && $existing->isLocked());
        if ($locked && ! $actor->isAdmin()) {
            abort(403, __('ui.time.locked'));
        }
        $dayTotal = TimeEntry::where('user_id', $user->id)->whereDate('work_date', $day->toDateString())->done()
            ->when($existing, fn ($q) => $q->whereKeyNot($existing->id))->sum('minutes');
        if ($dayTotal + $minutes > self::MAX_DAY_MINUTES) {
            throw ValidationException::withMessages(['duration' => __('ui.time.day_limit')]);
        }
    }

    /**
     * Hours of a project in a period, counting only the tasks the viewer may see. Per person
     * only for project leads and admins; everyone else gets totals without names.
     */
    public function projectSummary(Project $project, User $viewer, Carbon $from, Carbon $to): array
    {
        $tasks = $project->tasks()->visibleIn($project, $viewer)->with('department')->get()->keyBy('id');
        $restricted = $project->restrictsTasksFor($viewer);
        $entries = TimeEntry::where('project_id', $project->id)->done()
            ->betweenDates($from->toDateString(), $to->toDateString())
            ->where(fn ($q) => $q->whereIn('task_id', $tasks->keys()->all() ?: [0])->when(! $restricted, fn ($q) => $q->orWhereNull('task_id')))
            ->with('user:id,name')->get();

        $byTask = $entries->groupBy(fn ($e) => $e->task_id ?? 'x'.$e->task_code)->map(function ($g) use ($tasks) {
            $task = $tasks->get($g->first()->task_id);
            $estimate = $task?->estimate_hours !== null ? (int) round((float) $task->estimate_hours * 60) : null;
            $minutes = (int) $g->sum('minutes');

            return ['task' => $task, 'code' => $g->first()->task_code, 'title' => $task?->title, 'minutes' => $minutes, 'estimate' => $estimate,
                'over' => $estimate !== null && $minutes > $estimate];
        })->sortBy('code', SORT_NATURAL)->values();

        $byDepartment = $entries->groupBy(fn ($e) => $tasks->get($e->task_id)?->department?->id ?? 0)->map(fn ($g, $id) => [
            'department' => $id ? $tasks->get($g->first()->task_id)->department : null, 'minutes' => (int) $g->sum('minutes'),
        ])->sortByDesc('minutes')->values();

        $people = self::seesPeople($project, $viewer)
            ? $entries->groupBy('user_id')->map(fn ($g) => ['user' => $g->first()->user, 'minutes' => (int) $g->sum('minutes')])->sortByDesc('minutes')->values()
            : null;

        return [
            'total' => (int) $entries->sum('minutes'),
            'estimate' => (int) round($tasks->sum(fn ($t) => (float) $t->estimate_hours) * 60),
            'tasks' => $byTask, 'departments' => $byDepartment, 'people' => $people,
            'entries' => $people !== null ? $entries->sortByDesc('work_date')->values() : null,
        ];
    }

    /** Admins correcting someone else's time, or a locked day, leave a trace in the audit log. */
    private function auditCorrection(?array $before, TimeEntry $entry, User $actor, bool $deleted = false): void
    {
        $locked = ($before['locked'] ?? false) || $entry->isLocked();
        if ($entry->user_id === $actor->id && ! $locked) {
            return;
        }
        Audit::log('time.corrected', $entry->user_id, [
            'entry' => $entry->id, 'task' => $entry->task_code,
            'before' => $before ? array_diff_key($before, ['locked' => 1]) : null,
            'after' => $deleted ? null : ['work_date' => $entry->work_date->toDateString(), 'minutes' => $entry->minutes, 'note' => $entry->note],
        ], $actor);
    }
}
