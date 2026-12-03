<?php

namespace App\Http\Controllers;

use App\Exports\Table;
use App\Models\Department;
use App\Models\Process;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use App\Processes\RequestView;
use App\Services\Audit;
use App\Services\Requests;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class RequestController extends Controller
{
    public function __construct(private Requests $requests) {}

    /** What I can ask for, my own requests, and the coordination screens I have. */
    public function index(Request $request)
    {
        $user = $request->user();
        $processes = Process::active()->with('currentVersion')->orderBy('id')->get();
        $mine = Project::where('requester_id', $user->id)->with(['processVersion.process', 'openStages'])->latest()->get();

        return view('requests.index', [
            'processes' => $processes,
            'mine' => $mine,
            'questions' => $mine->where('request_status', 'info'),
            'tasks' => Task::where('assignee_id', $user->id)->open()->whereIn('project_id', $mine->pluck('id'))->with(['project', 'status'])->get(),
            'coordinated' => $processes->filter(fn (Process $p) => $user->seesEverything() || $p->isCoordinator($user)),
        ]);
    }

    public function create(Process $process)
    {
        abort_unless($process->is_active && $process->currentVersion, 404);

        return view('requests.form', ['process' => $process, 'def' => $process->definition()]);
    }

    public function store(Request $request, Process $process)
    {
        abort_unless($process->is_active && $process->currentVersion, 404);
        abort_if($request->user()->hasRole('auditor'), 403);
        $request->validate([
            'data' => 'array',
            'files' => 'array|max:10',
            'files.*' => 'file|max:'.config('portal.attachments.max_kb').'|extensions:'.implode(',', config('portal.attachments.extensions')),
        ]);
        $files = $process->definition()->allowsAttachments() ? (array) $request->file('files', []) : [];
        $project = $this->requests->submit($process, (array) $request->input('data', []), $files, $request->user());

        return redirect()->route('requests.index')->with('status', __('ui.request.sent', ['code' => $project->key]))->with('sent', $project->key);
    }

    /** The coordinator's screen: new requests, what needs attention, open work per department. */
    public function coordination(Request $request, Process $process)
    {
        $user = $request->user();
        abort_unless($process->isPublished(), 404);
        abort_unless($user->seesEverything() || $process->isCoordinator($user), 403);
        $def = $process->definition();
        $requests = $process->projects()->with(['requester', 'processVersion', 'members', 'openStages'])->latest()->get();
        $active = $requests->whereIn('request_status', ['active', 'info']);
        $ids = $active->pluck('id')->all() ?: [0];
        $departments = Department::whereIn('key', $def->departmentKeys())->orderBy('sort_order')->get();

        $open = Task::whereIn('project_id', $ids)->open()->with(['project', 'status', 'assignee', 'department'])->orderByRaw('due_date is null')->orderBy('due_date')->get();
        $matrix = [];
        foreach ($active as $p) {
            $team = $p->members->where('member_type', 'department')->pluck('member_id')->all();
            foreach ($departments as $d) {
                $tasks = $open->where('project_id', $p->id)->where('department_id', $d->id);
                $matrix[$p->id][$d->id] = in_array($d->id, $team, true)
                    ? ['open' => $tasks->count(), 'late' => $tasks->filter(fn (Task $t) => $t->isOverdue())->count()]
                    : null;
            }
        }
        $today = today_local();
        $attention = $active->filter(fn (Project $p) => ! $p->next_action || ($p->next_action_due && $p->next_action_due->lt($today)));
        $dept = $request->query('department');

        return view('requests.coordination', [
            'process' => $process, 'def' => $def, 'departments' => $departments,
            'new' => $requests->where('request_status', 'new'),
            'active' => $active->sortBy(fn (Project $p) => [$def->stageIndex($p->stage_key), $p->created_at]),
            'attention' => $attention,
            'blocked' => $open->filter(fn (Task $t) => $t->status->category === 'blocked'),
            'open' => is_numeric($dept) ? $open->where('department_id', (int) $dept) : $open,
            'matrix' => $matrix,
            'archive' => $requests->whereIn('request_status', ['done', 'rejected']),
            'kpis' => [
                'new' => $requests->where('request_status', 'new')->count(),
                'active' => $active->count(),
                'open' => $open->count(),
                'late' => $open->filter(fn (Task $t) => $t->isOverdue())->count(),
            ],
            'dept' => $dept,
        ]);
    }

    // ── Coordinator actions on one request ───────────────────────────────

    public function team(Request $request, Project $project)
    {
        $def = $this->manageable($request, $project);
        $data = $request->validate([
            'departments' => 'required|array|min:1',
            'departments.*' => [Rule::in($def->departmentKeys())],
            'assignee' => 'array',
            'assignee.*' => 'nullable|exists:users,id',
        ], ['departments.required' => __('ui.request.pick_department')]);
        $team = [];
        foreach ($data['departments'] as $key) {
            $team[$key] = $data['assignee'][$key] ?? null;
        }
        $added = $this->requests->formTeam($project, $team, $request->user());

        return back()->with('status', $added ? __('ui.request.team_saved', ['departments' => implode(', ', $added)]) : __('ui.saved'));
    }

    public function stage(Request $request, Project $project)
    {
        $def = $this->manageable($request, $project);
        $data = $request->validate(['stage' => ['required', Rule::in(array_column($def->stages(), 'key'))], 'note' => 'nullable|string|max:500']);
        $this->requests->setStage($project, $data['stage'], $request->user(), note: $data['note'] ?? null);

        return back()->with('status', __('ui.request.stage_saved', ['stage' => loc($def->stage($data['stage'])['name'])]));
    }

    /** Complete an open stage; the flow decides what opens next. */
    public function complete(Request $request, Project $project)
    {
        $def = $this->manageable($request, $project);
        $data = $request->validate(['stage' => ['required', Rule::in(array_column($def->stages(), 'key'))], 'override' => 'nullable|string|max:500']);
        $result = $this->requests->completeStage($project, $data['stage'], $request->user(), $data['override'] ?? null);

        return back()->with('status', __('ui.flow.completed_'.$result, ['stage' => loc($def->stage($data['stage'])['name'])]));
    }

    public function decision(Request $request, Project $project)
    {
        $def = $this->manageable($request, $project);
        $data = $request->validate([
            'decision' => ['required', Rule::in(array_column($def->decisions(), 'key'))],
            'note' => 'nullable|string|max:5000',
        ]);
        $this->requests->decide($project, $data['decision'], $data['note'] ?? null, $request->user());

        return back()->with('status', __('ui.request.decision_saved'));
    }

    public function info(Request $request, Project $project)
    {
        $this->manageable($request, $project);
        $data = $request->validate(['question' => 'required|string|max:5000']);
        $this->requests->askInfo($project, $data['question'], $request->user());

        return back()->with('status', __('ui.request.info_sent'));
    }

    public function reply(Request $request, Project $project)
    {
        abort_unless($project->isRequest() && $project->requester_id === $request->user()->id && $project->request_status === 'info', 403);
        $data = $request->validate(['answer' => 'required|string|max:10000']);
        $this->requests->reply($project, $data['answer'], $request->user());

        return back()->with('status', __('ui.request.reply_sent'));
    }

    public function close(Request $request, Project $project)
    {
        $this->manageable($request, $project);
        $data = $request->validate(['status' => 'required|in:done,rejected', 'note' => 'nullable|string|max:5000']);
        $this->requests->close($project, $data['status'], $request->user(), $data['note'] ?? null);

        return redirect()->route('projects.show', [$project, 'view' => 'request'])->with('status', __('ui.request.closed_'.$data['status']));
    }

    /** The design record (e.g. Ε19): answers, team, stages with dates, decision, tasks, history. */
    public function record(Request $request, Project $project)
    {
        $user = $request->user();
        $project->load(['members', 'requester', 'stageLog.user', 'owner']);
        abort_unless($project->isRequest() && $project->roleFor($user), 403);
        $restricted = $project->restrictsTasksFor($user);
        Audit::log('export.request_record', $project);

        return Pdf::loadView('pdf.record', [
            'project' => $project,
            'def' => $project->definition(),
            'sections' => RequestView::sections($project, $user),
            'team' => Department::whereIn('id', $project->members->where('member_type', 'department')->pluck('member_id'))->orderBy('sort_order')->get(),
            'tasks' => $project->roleFor($user) === 'requester' ? collect() : $project->tasks()->visibleIn($project, $user)->with(['status', 'assignee', 'department'])->orderBy('number')->get(),
            'activities' => $restricted ? collect() : $project->activities()->with('user')->reorder()->oldest('created_at')->oldest('id')->limit(200)->get(),
            'logo' => BrandController::logoDataUri(),
        ])->setPaper('a4')->download($project->key.'.pdf');
    }

    /** Every request of a process, for the coordinator, in Excel. */
    public function excel(Request $request, Process $process)
    {
        $user = $request->user();
        abort_unless($process->isPublished(), 404);
        abort_unless($user->seesEverything() || $process->isCoordinator($user), 403);
        $def = $process->definition();
        $fields = $def->fields();
        $rows = $process->projects()->with(['requester', 'openStages'])->orderBy('id')->get()->map(function (Project $p) use ($fields) {
            $d = $p->definition();
            $row = [$p->key, $p->title, __('ui.request.statuses.'.$p->request_status), $p->stageNames(),
                $p->decision ? loc($d->decision($p->decision)['label'] ?? $p->decision) : '', $p->requester?->name ?? '', local_dt($p->created_at, 'd/m/Y')];
            foreach ($fields as $key => $f) {
                $row[] = isset($p->request_data[$key]) ? $d->display($f, $p->request_data[$key]) : '';
            }

            return $row;
        })->all();
        Audit::log('export.requests_excel', null, ['process' => $process->key, 'rows' => count($rows)]);

        return (new Table($def->name()))->sheet($def->name(), array_merge([
            __('ui.request.number'), __('ui.project.fields.title'), __('ui.request.status'), __('ui.request.stage'),
            __('ui.request.decision'), __('ui.request.requester'), __('ui.request.submitted'),
        ], array_map(fn ($f) => loc($f['label']), array_values($fields))), $rows)->download($process->key.'-'.now()->format('Ymd').'.xlsx');
    }

    /** Only the process coordinators (and admins) steer a request, and only while it is open. */
    private function manageable(Request $request, Project $project)
    {
        $project->load('members');
        abort_unless($project->isRequest() && $project->canManage($request->user()), 403);
        abort_if(in_array($project->request_status, ['done', 'rejected'], true), 403);

        return $project->definition();
    }

    /** People of a department, for the "responsible" pickers. */
    public static function departmentPeople(array $keys): array
    {
        return Department::whereIn('key', $keys)->with(['users' => fn ($u) => $u->where('is_active', true)])->get()
            ->mapWithKeys(fn (Department $d) => [$d->key => $d->users->map(fn (User $u) => ['id' => $u->id, 'name' => $u->name])->values()->all()])->all();
    }
}
