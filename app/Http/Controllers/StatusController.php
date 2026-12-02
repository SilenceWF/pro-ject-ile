<?php

namespace App\Http\Controllers;

use App\Models\Project;
use App\Models\TaskStatus;
use App\Services\History;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** A project's own columns (task statuses). Each one belongs to a category the app understands. */
class StatusController extends Controller
{
    public function store(Request $request, Project $project)
    {
        $this->authorizeManage($request, $project);
        $data = $this->validated($request);
        $project->statuses()->create($data + ['position' => (int) $project->statuses()->max('position') + 1]);
        History::record($project, 'status.changed_set', ['name' => $data['name']]);

        return back()->with('status', __('ui.saved'));
    }

    public function update(Request $request, Project $project, TaskStatus $status)
    {
        $this->authorizeManage($request, $project);
        abort_unless($status->project_id === $project->id, 404);
        $data = $this->validated($request);
        $status->update($data);
        History::record($project, 'status.changed_set', ['name' => $status->label()]);

        return back()->with('status', __('ui.saved'));
    }

    /** Move left or right on the board. */
    public function reorder(Request $request, Project $project, TaskStatus $status)
    {
        $this->authorizeManage($request, $project);
        abort_unless($status->project_id === $project->id, 404);
        $dir = $request->input('dir') === 'left' ? -1 : 1;
        $list = $project->statuses()->get()->values();
        $i = $list->search(fn ($s) => $s->id === $status->id);
        $j = $i + $dir;
        if ($j >= 0 && $j < $list->count()) {
            [$a, $b] = [$list[$i], $list[$j]];
            [$pa, $pb] = [$a->position, $b->position];
            $a->update(['position' => $pb === $pa ? $pa + $dir : $pb]);
            $b->update(['position' => $pa]);
        }

        return back();
    }

    public function destroy(Request $request, Project $project, TaskStatus $status)
    {
        $this->authorizeManage($request, $project);
        abort_unless($status->project_id === $project->id, 404);
        $others = $project->statuses()->whereKeyNot($status->id)->get();
        if ($others->where('category', $status->category)->isEmpty() && in_array($status->category, ['todo', 'done'], true)) {
            throw ValidationException::withMessages(['status' => __('ui.statuses.keep_one', ['category' => __('ui.statuses.categories.'.$status->category)])]);
        }
        // Tasks move to another column of the same kind (or the first column).
        $target = $others->firstWhere('category', $status->category) ?? $others->first();
        $project->tasks()->where('status_id', $status->id)->update(['status_id' => $target->id]);
        History::record($project, 'status.changed_set', ['name' => $status->label()]);
        $status->delete();

        return back()->with('status', __('ui.saved'));
    }

    private function authorizeManage(Request $request, Project $project): void
    {
        $project->load('members');
        abort_unless($project->canManage($request->user()), 403);
    }

    private function validated(Request $request): array
    {
        return $request->validate([
            'name' => 'required|string|max:40',
            'category' => ['required', Rule::in(TaskStatus::CATEGORIES)],
            'color' => ['required', 'regex:/^#[0-9a-fA-F]{6}$/'],
        ]);
    }
}
