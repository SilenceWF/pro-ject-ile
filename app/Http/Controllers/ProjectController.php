<?php

namespace App\Http\Controllers;

use App\Models\Department;
use App\Models\Project;
use App\Models\ProjectMember;
use App\Models\Task;
use App\Models\User;
use App\Models\WikiSpace;
use App\Processes\Definition;
use App\Processes\Flow;
use App\Processes\RequestView;
use App\Services\History;
use App\Services\TimeTracking;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class ProjectController extends Controller
{
    public const VIEWS = ['request', 'list', 'board', 'gantt', 'calendar', 'activity', 'time', 'wiki'];

    public function index(Request $request)
    {
        $user = $request->user();
        $scope = $request->query('scope') === 'archived' ? 'archived' : 'active';
        $q = trim((string) $request->query('q'));

        $projects = Project::query()->visibleTo($user)
            ->when($scope === 'archived', fn ($p) => $p->whereNotNull('archived_at'), fn ($p) => $p->whereNull('archived_at'))
            ->when($q !== '', fn ($p) => $p->where(fn ($p) => $p->where('title', 'like', "%$q%")->orWhere('key', 'like', "%$q%")))
            ->with(['owner', 'members'])
            ->withCount([
                'tasks as open_tasks_count' => fn ($t) => $t->open(),
                'tasks as overdue_tasks_count' => fn ($t) => $t->overdue(),
                'tasks as done_tasks_count' => fn ($t) => $t->whereHas('status', fn ($s) => $s->where('category', 'done')),
            ])
            ->orderByRaw("case status when 'active' then 0 when 'planned' then 1 when 'on_hold' then 2 else 3 end")
            ->orderBy('title')->get();

        return view('projects.index', compact('projects', 'scope', 'q'));
    }

    public function create(Request $request)
    {
        abort_unless($request->user()->canCreateProjects(), 403);

        return view('projects.form', ['project' => new Project([
            'visibility' => setting('projects.default_visibility', 'members'),
            'status' => 'active',
            'color' => '#F08A24',
            'owner_id' => $request->user()->id,
        ])] + $this->formData());
    }

    public function store(Request $request)
    {
        abort_unless($request->user()->canCreateProjects(), 403);
        $data = $this->validated($request);

        $project = DB::transaction(function () use ($data, $request) {
            $project = Project::create($data + ['created_by' => $request->user()->id]);
            foreach ((array) $request->input('departments', []) as $id) {
                if (Department::whereKey($id)->exists()) {
                    $project->members()->create(['member_type' => 'department', 'member_id' => (int) $id, 'role' => 'editor']);
                }
            }
            // The owner and whoever created the project lead it.
            foreach (array_filter(array_unique([$project->owner_id, $request->user()->id])) as $id) {
                $project->members()->firstOrCreate(['member_type' => 'user', 'member_id' => $id], ['role' => 'lead']);
            }

            return $project;
        });

        History::record($project, 'project.created', ['title' => $project->title, 'key' => $project->key]);

        return redirect()->route('projects.show', $project)->with('status', __('ui.project.created'));
    }

    public function show(Request $request, Project $project)
    {
        $user = $request->user();
        $project->load('members');
        abort_unless($role = $project->roleFor($user), 403);

        // Requests have no wiki: their departments see only their own work.
        $views = $project->isRequest() ? array_values(array_diff(self::VIEWS, ['wiki'])) : array_values(array_diff(self::VIEWS, ['request']));
        if ($role === 'requester') {
            $views = ['request']; // the requester follows the request, not the team's internal work
        }
        $view = in_array($request->query('view'), $views, true) ? $request->query('view') : $views[0];
        if ($view === 'wiki') {
            return redirect()->route('wiki.space', WikiSpace::forProject($project));
        }
        $statuses = $project->statuses;
        $filters = [
            'q' => trim((string) $request->query('q')),
            'assignee' => $request->query('assignee'),
            'department' => $request->query('department'),
            'priority' => $request->query('priority'),
            'show_done' => $request->boolean('done'),
        ];

        $tasks = $project->tasks()->visibleIn($project, $user)
            ->with(['status', 'assignee', 'department', 'dependencies:id,number'])
            ->withCount(['subtasks', 'comments', 'attachments'])
            ->withSum(['timeEntries as spent_minutes' => fn ($e) => $e->whereNotNull('minutes')], 'minutes')
            ->withCount(['checklist', 'checklist as checklist_done_count' => fn ($c) => $c->where('is_done', true)])
            ->when($filters['q'] !== '', fn ($t) => $t->where(fn ($t) => $t->where('title', 'like', '%'.$filters['q'].'%')->orWhere('number', ltrim(Str::after($filters['q'], $project->key.'-'), '#'))))
            ->when($filters['assignee'] === 'me', fn ($t) => $t->where('assignee_id', $user->id))
            ->when(is_numeric($filters['assignee']), fn ($t) => $t->where('assignee_id', (int) $filters['assignee']))
            ->when(is_numeric($filters['department']), fn ($t) => $t->where('department_id', (int) $filters['department']))
            ->when(in_array($filters['priority'], Task::PRIORITIES, true), fn ($t) => $t->where('priority', $filters['priority']))
            ->orderBy('position')->orderBy('id')
            ->get();

        $data = [
            'project' => $project, 'role' => $role, 'view' => $view, 'statuses' => $statuses, 'filters' => $filters,
            'canEdit' => $project->canEdit($user), 'canManage' => $project->canManage($user),
            'people' => $project->people(), 'departments' => $project->memberDepartments(),
            'progress' => $project->progress($user),
            'views' => $views,
        ];

        return view('projects.show', $data + match ($view) {
            'board' => ['tasks' => $tasks->whereNull('parent_id')],
            'gantt' => ['ganttTasks' => $this->ganttData($tasks)],
            'calendar' => $this->calendarData($request, $tasks),
            'activity' => ['activities' => $project->activities()->with(['user', 'task'])
                ->when($project->restrictsTasksFor($user), fn ($a) => $a->where(fn ($a) => $a->whereNull('task_id')->orWhereIn('task_id', $tasks->pluck('id')->all() ?: [0])))
                ->paginate(50)->withQueryString()],
            'request' => ['request' => $this->requestData($project, $user, $tasks)],
            'time' => $this->timeData($request, $project, $user),
            default => ['tasks' => $tasks, 'tree' => $this->tree($tasks, $filters['show_done'])],
        });
    }

    public function edit(Request $request, Project $project)
    {
        $project->load('members');
        abort_unless($project->canManage($request->user()), 403);

        return view('projects.form', ['project' => $project] + $this->formData());
    }

    public function update(Request $request, Project $project)
    {
        $project->load('members');
        abort_unless($project->canManage($request->user()), 403);
        $project->fill($this->validated($request, $project));
        $changed = array_keys($project->getDirty());
        $project->save();
        if ($changed) {
            History::record($project, 'project.updated', ['fields' => implode(', ', $changed)]);
        }

        return redirect()->route('projects.show', $project)->with('status', __('ui.saved'));
    }

    /** Next action and its date: the coordinator's one-line plan for the project. */
    public function nextAction(Request $request, Project $project)
    {
        $project->load('members');
        abort_unless($project->isRequest() ? $project->canManage($request->user()) : $project->canEdit($request->user()), 403);
        $data = $request->validate(['next_action' => 'nullable|string|max:255', 'next_action_due' => 'nullable|date']);
        $project->update($data);
        History::record($project, 'project.next_action', ['text' => $data['next_action'] ?: '—', 'due' => local_date($data['next_action_due'] ?? null)]);

        return back()->with('status', __('ui.saved'));
    }

    public function archive(Request $request, Project $project)
    {
        $project->load('members');
        abort_unless($project->canManage($request->user()), 403);
        $archive = ! $project->isArchived();
        $project->update(['archived_at' => $archive ? now() : null]);
        History::record($project, $archive ? 'project.archived' : 'project.restored');

        return redirect()->route($archive ? 'projects.index' : 'projects.show', $archive ? [] : $project)
            ->with('status', __($archive ? 'ui.project.archived' : 'ui.project.restored'));
    }

    public function destroy(Request $request, Project $project)
    {
        abort_unless($request->user()->isAdmin(), 403);
        $request->validate(['confirm' => ['required', Rule::in([$project->key])]], ['confirm.in' => __('ui.project.delete_mismatch')]);
        History::record($project, 'project.deleted', ['title' => $project->title, 'key' => $project->key]);
        $project->attachments()->get()->each->delete();
        foreach ($project->tasks()->with('attachments')->get() as $task) {
            $task->attachments->each->delete();
        }
        $project->delete();

        return redirect()->route('projects.index')->with('status', __('ui.project.deleted'));
    }

    // ── Members ───────────────────────────────────────────────────────────

    public function addMember(Request $request, Project $project)
    {
        $project->load('members');
        abort_unless($project->canManage($request->user()), 403);
        $data = $request->validate([
            'member' => ['required', 'regex:/^(user|department):\d+$/'],
            'role' => ['required', Rule::in(Project::ROLES)],
        ]);
        [$type, $id] = explode(':', $data['member']);
        $model = $type === 'user' ? User::findOrFail($id) : Department::findOrFail($id);
        $member = $project->members()->updateOrCreate(['member_type' => $type, 'member_id' => (int) $id], ['role' => $data['role']]);
        History::record($project, $member->wasRecentlyCreated ? 'member.added' : 'member.changed', [
            'name' => $model instanceof User ? $model->name : $model->label(), 'role' => __('ui.project.roles.'.$data['role']),
        ]);

        return back()->with('status', __('ui.saved'));
    }

    public function removeMember(Request $request, Project $project, ProjectMember $member)
    {
        $project->load('members');
        abort_unless($project->canManage($request->user()) && $member->project_id === $project->id, 403);
        $model = $member->member();
        $member->delete();
        History::record($project, 'member.removed', ['name' => $model instanceof User ? $model->name : ($model?->label() ?? '—')]);

        return back()->with('status', __('ui.saved'));
    }

    // ── Helpers ───────────────────────────────────────────────────────────

    private function requestData(Project $project, User $user, $tasks): array
    {
        $def = $project->definition();
        $project->load(['requester', 'stageLog.user']);

        return [
            'def' => $def,
            'sections' => RequestView::sections($project, $user),
            'myTasks' => $tasks->filter(fn (Task $t) => $t->assignee_id === $user->id && ! $t->isDone())->values(),
            'teamKeys' => Department::whereIn('id', $project->members->where('member_type', 'department')->pluck('member_id'))->pluck('key')->all(),
            'deptPeople' => RequestController::departmentPeople($def->departmentKeys()),
            'departmentsByKey' => Department::whereIn('key', $def->departmentKeys())->get()->keyBy('key'),
            'flow' => $this->flowData($project),
        ];
    }

    /** Open stages with what blocks them and where they lead; the diagram's state per stage. */
    private function flowData(Project $project): array
    {
        $flow = app(Flow::class);
        $def = $project->definition();
        $label = fn ($k) => in_array($k, Definition::TERMINALS, true) ? __('ui.flow.terminal.'.$k) : loc($def->stage($k)['name'] ?? $k);
        $open = $flow->open($project)->map(fn ($row) => [
            'row' => $row, 'key' => $row->stage_key, 'name' => $label($row->stage_key),
            'missing' => $flow->gate($project, $row),
            'to' => array_map(fn ($k) => ['key' => $k, 'name' => $label($k)], $flow->destinations($project, $row)),
            'needsDecision' => ! empty($def->stage($row->stage_key)['requires']['decision']) || ! empty($def->stage($row->stage_key)['routes']),
        ])->values();

        // For the diagram: done (with date), open, skipped, not reached.
        $states = [];
        foreach ($project->stageLog as $row) {
            $states[$row->stage_key] = ['state' => $row->left_at === null ? 'open' : ($row->skipped ? 'skipped' : 'done'),
                'date' => local_dt($row->entered_at, 'd/m'), 'decision' => $row->decision];
        }

        return ['open' => $open, 'states' => $states, 'ready' => $flow->readyToClose($project), 'hasFlow' => $def->hasFlow()];
    }

    private function formData(): array
    {
        return [
            'users' => User::where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'allDepartments' => Department::orderBy('sort_order')->get(),
        ];
    }

    private function validated(Request $request, ?Project $project = null): array
    {
        $request->merge(['key' => Str::upper(trim((string) $request->input('key')))]);
        $data = $request->validate([
            'title' => 'required|string|max:160',
            'key' => ['required', 'string', 'max:12', 'regex:/^[A-Z][A-Z0-9]*$/', Rule::unique('projects', 'key')->ignore($project?->id)],
            'description' => 'nullable|string|max:20000',
            'color' => ['required', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'owner_id' => 'nullable|exists:users,id',
            'visibility' => 'required|in:members,public',
            'status' => ['required', Rule::in(Project::STATUSES)],
            'start_date' => 'nullable|date',
            'due_date' => 'nullable|date|after_or_equal:start_date',
        ], ['key.regex' => __('ui.project.key_rule')]);
        $data['color'] = strtoupper($data['color']);

        return $data;
    }

    /** Top-level tasks with their subtasks underneath, done ones optional. */
    private function tree($tasks, bool $showDone)
    {
        $visible = $showDone ? $tasks : $tasks->reject(fn (Task $t) => $t->isDone());
        $children = $visible->whereNotNull('parent_id')->groupBy('parent_id');
        $ids = $visible->pluck('id')->flip();

        // A subtask whose parent is filtered out is shown at the top level.
        return $visible->filter(fn (Task $t) => ! $t->parent_id || ! isset($ids[$t->parent_id]))
            ->map(fn (Task $t) => ['task' => $t, 'children' => $children->get($t->id, collect())])
            ->values();
    }

    private function ganttData($tasks): array
    {
        return $tasks->map(function (Task $t) {
            $start = $t->start_date ?? $t->due_date ?? $t->created_at;
            $end = $t->due_date ?? $t->start_date ?? $start;
            if ($end->lt($start)) {
                $end = $start;
            }

            return [
                'id' => 't'.$t->id,
                'task_id' => $t->id,
                'name' => $t->project_id ? '#'.$t->number.' '.$t->title : $t->title,
                'start' => $start->format('Y-m-d'),
                'end' => $end->format('Y-m-d'),
                'progress' => $t->isDone() ? 100 : ($t->status->category === 'doing' ? 50 : 0),
                'dependencies' => $t->dependencies->map(fn ($d) => 't'.$d->id)->implode(','),
                // frappe-gantt accepts a single class token.
                'custom_class' => 'g-'.$t->status->category.($t->isOverdue() ? '-late' : ''),
                'url' => route('tasks.show', $t),
                'has_dates' => (bool) ($t->start_date || $t->due_date),
            ];
        })->values()->all();
    }

    private function calendarData(Request $request, $tasks): array
    {
        $month = preg_match('/^\d{4}-\d{2}$/', (string) $request->query('month'))
            ? Carbon::createFromFormat('Y-m-d', $request->query('month').'-01')->startOfDay()
            : today_local()->startOfMonth();
        $start = $month->copy()->startOfWeek(Carbon::MONDAY);
        $end = $month->copy()->endOfMonth()->endOfWeek(Carbon::SUNDAY);

        $byDay = $tasks->filter(fn (Task $t) => $t->due_date && $t->due_date->between($start, $end))
            ->groupBy(fn (Task $t) => $t->due_date->format('Y-m-d'));

        $days = [];
        for ($d = $start->copy(); $d->lte($end); $d->addDay()) {
            $days[] = ['date' => $d->copy(), 'tasks' => $byDay->get($d->format('Y-m-d'), collect())];
        }

        return ['month' => $month, 'days' => $days, 'undated' => $tasks->filter(fn (Task $t) => ! $t->due_date && ! $t->isDone())->count()];
    }

    private function timeData(Request $request, Project $project, User $user): array
    {
        [$from, $to] = self::period($request);

        return ['time' => app(TimeTracking::class)->projectSummary($project, $user, $from, $to), 'from' => $from, 'to' => $to,
            'seesPeople' => TimeTracking::seesPeople($project, $user)];
    }

    /** The period of the time view: ?from=&to= (default: the whole project, i.e. the last 5 years). */
    public static function period(Request $request): array
    {
        $parse = function (?string $v, Carbon $default) {
            try {
                return $v ? Carbon::createFromFormat('Y-m-d', $v)->startOfDay() : $default;
            } catch (\Throwable) {
                return $default;
            }
        };
        $to = $parse($request->query('to'), today_local());
        $from = $parse($request->query('from'), today_local()->subYears(5));

        return $from->gt($to) ? [$to, $from] : [$from, $to];
    }
}
