<?php

namespace App\Services;

use App\Models\Project;
use App\Models\Task;
use App\Models\TaskStatus;
use App\Models\User;
use App\Notifications\TaskAssigned;
use App\Notifications\TaskStatusChanged;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

/** Creating and changing tasks, with history and notifications in one place. */
class Tasks
{
    public const FIELDS = ['title', 'description', 'status_id', 'priority', 'assignee_id', 'department_id', 'start_date', 'due_date', 'estimate_hours', 'parent_id'];

    public function create(Project $project, array $data, User $actor): Task
    {
        $task = DB::transaction(function () use ($project, $data, $actor) {
            $status = isset($data['status_id'])
                ? $project->statuses()->findOrFail($data['status_id'])
                : $project->statuses()->first();
            $position = (float) $project->tasks()->where('status_id', $status->id)->max('position') + 1;

            return $project->tasks()->create(Arr::only($data, self::FIELDS) + [
                'number' => $project->nextTaskNumber(),
                'status_id' => $status->id,
                'priority' => $data['priority'] ?? 'normal',
                'position' => $position,
                'created_by' => $actor->id,
                'source_key' => $data['source_key'] ?? null,
                'completed_at' => $status->category === 'done' ? now() : null,
            ]);
        });

        $task->setRelation('project', $project);
        History::record($project, 'task.created', ['code' => $task->code(), 'title' => $task->title], $task, $actor);
        $this->notifyAssignment($task, $actor);

        return $task;
    }

    /** Apply changes; returns the list of changed field names. */
    public function update(Task $task, array $data, User $actor): array
    {
        $before = $task->only(self::FIELDS);
        $task->fill(Arr::only($data, self::FIELDS));

        if ($task->isDirty('status_id')) {
            $status = TaskStatus::where('project_id', $task->project_id)->findOrFail($task->status_id);
            $task->completed_at = $status->category === 'done' ? ($task->completed_at ?? now()) : null;
            $task->setRelation('status', $status);
        }
        if ($task->isDirty('parent_id') && $task->parent_id) {
            $parent = Task::where('project_id', $task->project_id)->findOrFail($task->parent_id);
            abort_if($parent->id === $task->id || $parent->parent_id === $task->id, 422);
        }

        $changed = array_keys($task->getDirty());
        if (! $changed) {
            return [];
        }
        $task->save();

        $project = $task->project;
        foreach ($changed as $field) {
            if ($field === 'completed_at') {
                continue;
            }
            $data = ['code' => $task->code(), 'field' => __('ui.task.fields.'.$field)];
            match ($field) {
                'status_id' => History::record($project, 'task.status', $data + ['to' => $task->status->label()], $task, $actor),
                'assignee_id' => History::record($project, 'task.assigned', $data + ['to' => $task->assignee?->name ?? '—'], $task, $actor),
                'department_id' => History::record($project, 'task.assigned', $data + ['to' => $task->department?->label() ?? '—'], $task, $actor),
                'due_date', 'start_date' => History::record($project, 'task.dates', $data + ['to' => local_date($task->{$field})], $task, $actor),
                default => History::record($project, 'task.updated', $data, $task, $actor),
            };
        }

        if (in_array('assignee_id', $changed, true) || (in_array('department_id', $changed, true) && ! $task->assignee_id)) {
            $this->notifyAssignment($task, $actor);
        }
        if (in_array('status_id', $changed, true) && in_array($task->status->category, ['done', 'blocked'], true)) {
            $this->notifyStatus($task, $actor);
        }

        return $changed;
    }

    /** Board drag-and-drop: a new column and a place between two neighbours. */
    public function move(Task $task, int $statusId, ?float $position, User $actor): void
    {
        $data = ['status_id' => $statusId];
        $task->position = $position ?? ((float) $task->project->tasks()->where('status_id', $statusId)->max('position') + 1);
        $this->update($task, $data, $actor);
        if ($task->isDirty('position')) {
            $task->save();
        }
    }

    private function notifyAssignment(Task $task, User $actor): void
    {
        if ($task->assignee && $task->assignee->id !== $actor->id && $task->assignee->is_active) {
            $task->assignee->notify(new TaskAssigned($task, $actor));
        } elseif (! $task->assignee_id && $task->department) {
            // With a team mailbox, one email goes there (in the company language) and members get
            // the in-app notice; otherwise each member gets an email in their own language.
            $mailbox = $task->department->notify_email;
            $people = $task->department->users()->where('is_active', true)->where('users.id', '!=', $actor->id)->get();
            Notification::send($people, new TaskAssigned($task, $actor, viaMail: ! $mailbox));
            if ($mailbox) {
                Notification::route('mail', $mailbox)->notify((new TaskAssigned($task, $actor))->locale((string) setting('default_locale', config('app.locale'))));
            }
        }
    }

    /** Done or blocked: tell the project's leads (owner and lead members), except whoever did it. */
    private function notifyStatus(Task $task, User $actor): void
    {
        $leads = $this->leads($task->project)->reject(fn (User $u) => $u->id === $actor->id);
        Notification::send($leads, new TaskStatusChanged($task, $actor));
    }

    public function leads(Project $project)
    {
        $ids = $project->members->where('member_type', 'user')->where('role', 'lead')->pluck('member_id')->push($project->owner_id)->filter()->unique();

        return User::whereIn('id', $ids->all() ?: [0])->where('is_active', true)->get();
    }
}
