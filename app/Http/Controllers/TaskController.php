<?php

namespace App\Http\Controllers;

use App\Models\Attachment;
use App\Models\ChecklistItem;
use App\Models\Comment;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use App\Notifications\Mentioned;
use App\Services\History;
use App\Services\Tasks;
use App\Services\TimeTracking;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class TaskController extends Controller
{
    public function __construct(private Tasks $tasks) {}

    public function store(Request $request, Project $project)
    {
        $project->load('members');
        abort_unless($project->canEdit($request->user()) && ! $project->isArchived(), 403);
        $data = $this->validated($request, $project, creating: true);
        $task = $this->tasks->create($project, $data, $request->user());

        if ($request->expectsJson()) {
            return response()->json(['id' => $task->id, 'code' => $task->code(), 'url' => route('tasks.show', $task)]);
        }

        return $request->boolean('open')
            ? redirect()->route('tasks.show', $task)
            : back()->with('status', __('ui.task.created', ['code' => $task->code()]));
    }

    public function show(Request $request, Task $task)
    {
        $project = $task->project->load('members');
        abort_unless($task->visibleTo($request->user()), 403);

        $task->load(['status', 'assignee', 'department', 'creator', 'parent', 'dependencies.status',
            'subtasks' => fn ($q) => $q->visibleIn($project, $request->user()), 'subtasks.status', 'subtasks.assignee', 'checklist', 'comments.user', 'attachments.user']);

        return view('tasks.show', [
            'task' => $task,
            'project' => $project,
            'canUpdate' => $task->canUpdate($request->user()),
            'canEdit' => $project->canEdit($request->user()),
            'statuses' => $project->statuses,
            'people' => $project->people(),
            'departments' => $project->memberDepartments(),
            'activities' => $task->activities()->with('user')->limit(40)->get(),
            'time' => $this->timeCard($task, $request->user()),
            'candidates' => $project->tasks()->visibleIn($project, $request->user())->whereKeyNot($task->id)->whereNotIn('id', $task->dependencies->pluck('id'))->orderBy('number')->get(['id', 'number', 'title']),
        ]);
    }

    public function update(Request $request, Task $task)
    {
        $this->authorizeUpdate($request, $task);
        $data = $this->validated($request, $task->project, task: $task);
        // People who are only assignees (not editors) may change status, dates and description, not ownership.
        if (! $task->project->canEdit($request->user())) {
            $data = array_intersect_key($data, array_flip(['status_id', 'description', 'start_date', 'due_date']));
        }
        $changed = $this->tasks->update($task, $data, $request->user());

        if ($request->expectsJson()) {
            return response()->json(['ok' => true, 'changed' => $changed, 'late' => $task->fresh(['status', 'project'])->isOverdue()]);
        }

        return back()->with('status', __('ui.saved'));
    }

    /** Board drag-and-drop. */
    public function move(Request $request, Task $task)
    {
        $this->authorizeUpdate($request, $task);
        $data = $request->validate([
            'status_id' => ['required', Rule::exists('task_statuses', 'id')->where('project_id', $task->project_id)],
            'before' => 'nullable|integer',
            'after' => 'nullable|integer',
        ]);
        // Place between the neighbours the card was dropped between.
        $before = isset($data['before']) ? Task::where('project_id', $task->project_id)->find($data['before'])?->position : null;
        $after = isset($data['after']) ? Task::where('project_id', $task->project_id)->find($data['after'])?->position : null;
        $position = match (true) {
            $before !== null && $after !== null => ($before + $after) / 2,
            $before !== null => $before + 1,
            $after !== null => $after - 1,
            default => null,
        };
        $this->tasks->move($task, (int) $data['status_id'], $position, $request->user());

        return response()->json(['ok' => true]);
    }

    public function destroy(Request $request, Task $task)
    {
        $project = $task->project->load('members');
        abort_unless($project->canEdit($request->user()) && ! $project->isArchived(), 403);
        $code = $task->code();
        foreach ($task->subtasks()->with('attachments')->get()->push($task) as $t) {
            $t->attachments->each->delete();
        }
        $task->delete();
        History::record($project, 'task.deleted', ['code' => $code, 'title' => $task->title]);

        return redirect()->route('projects.show', $project)->with('status', __('ui.task.deleted', ['code' => $code]));
    }

    // ── Dependencies ──────────────────────────────────────────────────────

    public function addDependency(Request $request, Task $task)
    {
        $this->authorizeEdit($request, $task);
        $data = $request->validate(['depends_on_id' => ['required', Rule::exists('tasks', 'id')->where('project_id', $task->project_id)]]);
        $other = Task::findOrFail($data['depends_on_id']);
        if ($other->id === $task->id || $this->dependsOn($other, $task->id)) {
            throw ValidationException::withMessages(['depends_on_id' => __('ui.task.dependency_cycle')]);
        }
        $task->dependencies()->syncWithoutDetaching([$other->id]);
        History::record($task->project, 'task.dependency', ['code' => $task->code(), 'other' => $other->code()], $task);

        return back()->with('status', __('ui.saved'));
    }

    public function removeDependency(Request $request, Task $task, Task $other)
    {
        $this->authorizeEdit($request, $task);
        $task->dependencies()->detach($other->id);

        return back()->with('status', __('ui.saved'));
    }

    // ── Checklist ─────────────────────────────────────────────────────────

    public function addChecklist(Request $request, Task $task)
    {
        $this->authorizeUpdate($request, $task);
        $data = $request->validate(['title' => 'required|string|max:255']);
        $task->checklist()->create($data + ['position' => (int) $task->checklist()->max('position') + 1]);

        return back();
    }

    public function toggleChecklist(Request $request, Task $task, ChecklistItem $item)
    {
        $this->authorizeUpdate($request, $task);
        abort_unless($item->task_id === $task->id, 404);
        $item->update(['is_done' => ! $item->is_done]);

        return $request->expectsJson() ? response()->json(['done' => $item->is_done]) : back();
    }

    public function removeChecklist(Request $request, Task $task, ChecklistItem $item)
    {
        $this->authorizeUpdate($request, $task);
        abort_unless($item->task_id === $task->id, 404);
        $item->delete();

        return back();
    }

    // ── Comments (on tasks and projects) ──────────────────────────────────

    public function comment(Request $request, Task $task)
    {
        $project = $task->project->load('members');
        abort_unless($task->visibleTo($request->user()) && ! $request->user()->hasRole('auditor') && ! $project->isArchived(), 403);

        return $this->storeComment($request, $task, $project, $task);
    }

    public function commentProject(Request $request, Project $project)
    {
        $project->load('members');
        abort_unless($project->roleFor($request->user()) && ! $request->user()->hasRole('auditor') && ! $project->isArchived(), 403);

        return $this->storeComment($request, $project, $project, null);
    }

    public function deleteComment(Request $request, Comment $comment)
    {
        abort_unless($comment->user_id === $request->user()->id || $request->user()->isAdmin(), 403);
        $comment->delete();

        return back();
    }

    private function storeComment(Request $request, Task|Project $on, Project $project, ?Task $task)
    {
        $data = $request->validate(['body' => 'required|string|max:10000']);
        $comment = $on->comments()->create(['user_id' => $request->user()->id, 'body' => $data['body']]);
        History::record($project, 'comment.added', ['code' => $task?->code() ?? $project->key, 'excerpt' => Str::limit($data['body'], 80)], $task);

        // @Name mentions: notify people of the project whose name appears after '@'.
        $mentioned = $project->people()->filter(fn (User $u) => $u->id !== $request->user()->id
            && mb_stripos($data['body'], '@'.$u->name) !== false);
        Notification::send($mentioned, new Mentioned($comment, $request->user()));

        return redirect()->to(url()->previous().'#comments');
    }

    // ── Attachments ───────────────────────────────────────────────────────

    public function attach(Request $request, Task $task)
    {
        $this->authorizeUpdate($request, $task);

        return $this->storeAttachment($request, $task, $task->project, $task);
    }

    public function attachProject(Request $request, Project $project)
    {
        $project->load('members');
        abort_unless($project->canEdit($request->user()) && ! $project->isArchived(), 403);

        return $this->storeAttachment($request, $project, $project, null);
    }

    private function storeAttachment(Request $request, Task|Project $on, Project $project, ?Task $task)
    {
        $request->validate([
            'files' => 'required|array|max:10',
            'files.*' => 'file|max:'.config('portal.attachments.max_kb').'|extensions:'.implode(',', config('portal.attachments.extensions')),
        ]);
        foreach ($request->file('files') as $file) {
            $path = $file->store('attachments/'.$project->id, 'local');
            $a = $on->attachments()->create([
                'project_id' => $project->id,
                'user_id' => $request->user()->id,
                'path' => $path,
                'original_name' => Str::limit($file->getClientOriginalName(), 250, ''),
                'mime' => $file->getMimeType(),
                'size' => $file->getSize(),
            ]);
            History::record($project, 'attachment.added', ['name' => $a->original_name, 'code' => $task?->code() ?? $project->key], $task);
        }

        return back()->with('status', __('ui.attachments.added'));
    }

    public function download(Request $request, Attachment $attachment)
    {
        $project = $attachment->project->load('members');
        $on = $attachment->attachable;
        abort_unless($on instanceof Task ? $on->visibleTo($request->user()) : $project->roleFor($request->user()), 403);
        abort_unless(Storage::disk('local')->exists($attachment->path), 404);

        $inline = $request->boolean('inline') && ($attachment->isImage() || $attachment->mime === 'application/pdf');

        return Storage::disk('local')->response($attachment->path, $attachment->original_name, [
            'Content-Type' => $attachment->mime ?: 'application/octet-stream',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'; img-src 'self' data:; style-src 'unsafe-inline'",
        ], $inline ? 'inline' : 'attachment');
    }

    public function deleteAttachment(Request $request, Attachment $attachment)
    {
        $project = $attachment->project->load('members');
        abort_unless($attachment->user_id === $request->user()->id || $project->canManage($request->user()), 403);
        $task = $attachment->attachable instanceof Task ? $attachment->attachable : null;
        History::record($project, 'attachment.deleted', ['name' => $attachment->original_name, 'code' => $task?->code() ?? $project->key], $task);
        $attachment->delete();

        return back()->with('status', __('ui.attachments.deleted'));
    }

    // ── Helpers ───────────────────────────────────────────────────────────

    private function authorizeUpdate(Request $request, Task $task): void
    {
        $task->project->load('members');
        abort_unless($task->canUpdate($request->user()), 403);
    }

    private function authorizeEdit(Request $request, Task $task): void
    {
        $task->project->load('members');
        abort_unless($task->project->canEdit($request->user()) && ! $task->project->isArchived(), 403);
    }

    private function dependsOn(Task $task, int $targetId, int $depth = 0): bool
    {
        if ($depth > 50) {
            return true;
        }
        foreach ($task->dependencies()->pluck('tasks.id') as $id) {
            if ($id === $targetId || $this->dependsOn(Task::find($id), $targetId, $depth + 1)) {
                return true;
            }
        }

        return false;
    }

    private function validated(Request $request, Project $project, bool $creating = false, ?Task $task = null): array
    {
        $rules = [
            'title' => [$creating ? 'required' : 'sometimes', 'string', 'max:255'],
            'description' => 'sometimes|nullable|string|max:20000',
            'status_id' => ['sometimes', Rule::exists('task_statuses', 'id')->where('project_id', $project->id)],
            'priority' => ['sometimes', Rule::in(Task::PRIORITIES)],
            'assignee_id' => 'sometimes|nullable|exists:users,id',
            'department_id' => 'sometimes|nullable|exists:departments,id',
            'start_date' => 'sometimes|nullable|date',
            'due_date' => 'sometimes|nullable|date',
            'estimate_hours' => 'sometimes|nullable|numeric|min:0|max:9999',
            'parent_id' => ['sometimes', 'nullable', Rule::exists('tasks', 'id')->where('project_id', $project->id)],
        ];
        $data = $request->validate($rules);

        $start = array_key_exists('start_date', $data) ? $data['start_date'] : $task?->start_date?->format('Y-m-d');
        $due = array_key_exists('due_date', $data) ? $data['due_date'] : $task?->due_date?->format('Y-m-d');
        if ($start && $due && $due < $start) {
            throw ValidationException::withMessages(['due_date' => __('ui.task.due_before_start')]);
        }

        return $data;
    }

    /** What the task page shows about time: the total for everyone, entries only for whom may see them. */
    private function timeCard(Task $task, User $user): array
    {
        $time = app(TimeTracking::class);
        $seesPeople = TimeTracking::seesPeople($task->project, $user);
        $entries = $task->timeEntries()->done()->with('user:id,name')
            ->when(! $seesPeople, fn ($q) => $q->where('user_id', $user->id))
            ->orderByDesc('work_date')->orderByDesc('id')->get();
        $running = $time->running($user);

        return [
            'enabled' => TimeTracking::enabled(),
            'total' => (int) $task->timeEntries()->done()->sum('minutes'),
            'estimate' => $task->estimate_hours !== null ? (int) round((float) $task->estimate_hours * 60) : null,
            'entries' => $entries,
            'seesPeople' => $seesPeople,
            'canLog' => $time->canLog($task, $user),
            'running' => $running?->task_id === $task->id ? $running : null,
            'service' => $time,
        ];
    }
}
