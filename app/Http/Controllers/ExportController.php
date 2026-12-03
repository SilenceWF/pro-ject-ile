<?php

namespace App\Http\Controllers;

use App\Exports\Table;
use App\Models\Project;
use App\Models\Task;
use App\Models\TimeEntry;
use App\Models\User;
use App\Services\Audit;
use App\Services\TimeTracking;
use App\Support\SystemCheck;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;

/** Excel and PDF exports. Every export is recorded in the audit log. */
class ExportController extends Controller
{
    public function projectExcel(Request $request, Project $project, SystemCheck $system)
    {
        $project->load('members');
        abort_unless(in_array($project->roleFor($request->user()), ['lead', 'editor', 'viewer'], true), 403);
        if ($missing = array_merge($system->missingFor('zip'), $system->missingFor('excel'))) {
            return back()->withErrors(['export' => __('admin.system.missing', ['ext' => implode(', ', $missing)])]);
        }

        $tasks = $this->tasks($project, $request->user());
        $f = fn (string $k) => __('ui.task.fields.'.$k);
        $rows = $tasks->map(fn (Task $t) => [
            $project->key.'-'.$t->number,
            $t->parent ? $project->key.'-'.$t->parent->number : '',
            $t->title,
            $t->status->label(),
            __('ui.priority.'.$t->priority),
            $t->assignee?->name ?? '',
            $t->department?->label() ?? '',
            $t->start_date?->format('d/m/Y') ?? '',
            $t->due_date?->format('d/m/Y') ?? '',
            $t->completed_at ? local_dt($t->completed_at, 'd/m/Y') : '',
            $t->dependencies->map(fn ($d) => $project->key.'-'.$d->number)->implode(', '),
            (string) $t->description,
        ])->all();
        $late = $tasks->values()->filter(fn (Task $t) => $t->isOverdue())->keys()->all();

        Audit::log('export.project_excel', $project, ['tasks' => count($rows)]);

        return (new Table($project->title))
            ->sheet($project->key, [
                __('ui.export.code'), $f('parent_id'), $f('title'), $f('status_id'), $f('priority'), $f('assignee_id'),
                $f('department_id'), $f('start_date'), $f('due_date'), __('ui.export.completed'), __('ui.task.depends_on'), $f('description'),
            ], $rows, $late)
            ->download($project->key.'-'.now()->format('Ymd').'.xlsx');
    }

    public function projectPdf(Request $request, Project $project)
    {
        $project->load(['members', 'owner']);
        abort_unless(in_array($project->roleFor($request->user()), ['lead', 'editor', 'viewer'], true), 403);
        Audit::log('export.project_pdf', $project);

        return Pdf::loadView('pdf.project', [
            'project' => $project,
            'tasks' => $this->tasks($project, $request->user()),
            'team' => $this->team($project),
            'progress' => $project->progress(),
            'activities' => $project->restrictsTasksFor($request->user()) ? collect() : $project->activities()->with(['user'])->limit(60)->get(),
            'logo' => BrandController::logoDataUri(),
        ])->setPaper('a4')->download($project->key.'-'.now()->format('Ymd').'.pdf');
    }

    /** Admin overview: open and late work per project and per department. */
    public function overview(Request $request, SystemCheck $system)
    {
        if ($missing = array_merge($system->missingFor('zip'), $system->missingFor('excel'))) {
            return back()->withErrors(['export' => __('admin.system.missing', ['ext' => implode(', ', $missing)])]);
        }
        $data = app(Admin\DashboardController::class)->data();
        $p = fn (string $k) => __('ui.project.fields.'.$k);

        $projects = $data['projects']->map(fn (Project $x) => [
            $x->key, $x->title, __('ui.project.statuses.'.$x->status), $x->owner?->name ?? '',
            $x->open_tasks_count, $x->overdue_tasks_count, $x->blocked_tasks_count,
            (string) $x->next_action, $x->next_action_due?->format('d/m/Y') ?? '', $x->due_date?->format('d/m/Y') ?? '',
        ])->all();
        $departments = $data['departments']->map(fn ($d) => [$d->label(), $d->users_count, $d->open_count, $d->overdue_count])->all();
        $overdue = Task::overdue()->whereHas('project', fn ($q) => $q->active())->with(['project', 'assignee', 'department', 'status'])->orderBy('due_date')->get()
            ->map(fn (Task $t) => [$t->code(), $t->title, $t->project->title, $t->assignee?->name ?? '', $t->department?->label() ?? '', $t->due_date->format('d/m/Y'), $t->status->label()])->all();

        Audit::log('export.overview');

        return (new Table(__('admin.dashboard.title')))
            ->sheet(__('admin.dashboard.projects'), [$p('key'), $p('title'), $p('status'), $p('owner'), __('admin.dashboard.kpi.open'), __('admin.dashboard.kpi.overdue'), __('ui.status.blocked'), __('ui.project.next_action'), __('ui.project.until'), $p('due_date')], $projects)
            ->sheet(__('admin.dashboard.departments'), [__('ui.task.fields.department_id'), __('admin.export.people'), __('admin.dashboard.kpi.open'), __('admin.dashboard.kpi.overdue')], $departments)
            ->sheet(__('ui.home.groups.overdue'), [__('ui.export.code'), __('ui.task.fields.title'), __('ui.nav.projects'), __('ui.task.fields.assignee_id'), __('ui.task.fields.department_id'), __('ui.task.fields.due_date'), __('ui.task.fields.status_id')], $overdue, array_keys($overdue))
            ->download('overview-'.now()->format('Ymd').'.xlsx');
    }

    private function tasks(Project $project, User $user)
    {
        return $project->tasks()->visibleIn($project, $user)->with(['status', 'assignee', 'department', 'parent:id,number', 'dependencies:id,number'])
            ->orderByRaw('coalesce(parent_id, id)')->orderByRaw('parent_id is not null')->orderBy('number')->get();
    }

    private function team(Project $project): array
    {
        return $project->members->map(function ($m) {
            $model = $m->member();

            return $model ? ['name' => $m->member_type === 'user' ? $model->name : $model->label(), 'type' => $m->member_type, 'role' => $m->role] : null;
        })->filter()->values()->all();
    }

    /** Hours of one project: per task and department for everyone, per person for leads and admins. */
    public function projectTime(Request $request, Project $project, SystemCheck $system)
    {
        $user = $request->user();
        $project->load('members');
        abort_unless(in_array($project->roleFor($user), ['lead', 'editor', 'viewer'], true), 403);
        if ($missing = array_merge($system->missingFor('zip'), $system->missingFor('excel'))) {
            return back()->withErrors(['export' => __('admin.system.missing', ['ext' => implode(', ', $missing)])]);
        }
        [$from, $to] = ProjectController::period($request);
        $time = app(TimeTracking::class)->projectSummary($project, $user, $from, $to);
        $h = fn (?int $m) => $m === null ? '' : round($m / 60, 2);

        $book = (new Table($project->title))
            ->sheet(__('ui.time.by_task'), [__('ui.export.code'), __('ui.task.fields.title'), __('ui.time.hours'), __('ui.time.estimate'), __('ui.time.difference')],
                $time['tasks']->map(fn ($r) => [$r['code'], $r['title'] ?? __('ui.time.deleted_task'), $h($r['minutes']), $h($r['estimate']), $r['estimate'] === null ? '' : $h($r['minutes'] - $r['estimate'])])->all(),
                $time['tasks']->filter(fn ($r) => $r['over'])->keys()->all())
            ->sheet(__('ui.time.by_department'), [__('ui.task.fields.department_id'), __('ui.time.hours')],
                $time['departments']->map(fn ($r) => [$r['department']?->label() ?? '—', $h($r['minutes'])])->all());
        if ($time['people'] !== null) {
            $book->sheet(__('ui.time.by_person'), [__('admin.users.name'), __('ui.time.hours')], $time['people']->map(fn ($r) => [$r['user']->name, $h($r['minutes'])])->all())
                ->sheet(__('ui.time.entries'), [__('ui.time.date'), __('admin.users.name'), __('ui.export.code'), __('ui.time.hours'), __('ui.time.note')],
                    $time['entries']->map(fn ($e) => [$e->work_date->format('d/m/Y'), $e->user->name, $e->task_code, $h($e->minutes), (string) $e->note])->all());
        }
        Audit::log('export.project_time', $project, ['people' => $time['people'] !== null]);

        return $book->download($project->key.'-time-'.now()->format('Ymd').'.xlsx');
    }

    /** Admin: every hour logged in a period, per project, department and person. */
    public function adminTime(Request $request, SystemCheck $system)
    {
        if ($missing = array_merge($system->missingFor('zip'), $system->missingFor('excel'))) {
            return back()->withErrors(['export' => __('admin.system.missing', ['ext' => implode(', ', $missing)])]);
        }
        $from = $request->query('from') ? ProjectController::period($request)[0] : today_local()->startOfMonth();
        $to = $request->query('to') ? ProjectController::period($request)[1] : today_local();
        $entries = TimeEntry::done()->betweenDates($from->toDateString(), $to->toDateString())
            ->with(['user:id,name', 'project:id,key,title', 'task.department'])->orderBy('work_date')->get();
        $h = fn (int $m) => round($m / 60, 2);
        $sum = fn ($groups, $label) => $groups->map(fn ($g) => [$label($g->first()), $h((int) $g->sum('minutes'))])->sortByDesc(1)->values()->all();
        Audit::log('export.time_all', null, ['from' => $from->toDateString(), 'to' => $to->toDateString(), 'entries' => $entries->count()]);

        return (new Table(__('ui.time.title')))
            ->sheet(__('ui.time.by_project'), [__('ui.nav.projects'), __('ui.time.hours')], $sum($entries->groupBy('project_id'), fn ($e) => $e->project->key.' · '.$e->project->title))
            ->sheet(__('ui.time.by_department'), [__('ui.task.fields.department_id'), __('ui.time.hours')], $sum($entries->groupBy(fn ($e) => $e->task?->department_id ?? 0), fn ($e) => $e->task?->department?->label() ?? '—'))
            ->sheet(__('ui.time.by_person'), [__('admin.users.name'), __('ui.time.hours')], $sum($entries->groupBy('user_id'), fn ($e) => $e->user->name))
            ->sheet(__('ui.time.entries'), [__('ui.time.date'), __('admin.users.name'), __('ui.nav.projects'), __('ui.export.code'), __('ui.time.hours'), __('ui.time.note')],
                $entries->map(fn ($e) => [$e->work_date->format('d/m/Y'), $e->user->name, $e->project->title, $e->task_code, $h($e->minutes), (string) $e->note])->all())
            ->download('time-'.$from->format('Ymd').'-'.$to->format('Ymd').'.xlsx');
    }
}
