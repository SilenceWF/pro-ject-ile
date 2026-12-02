<?php

namespace App\Http\Controllers;

use App\Exports\Table;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use App\Services\Audit;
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
}
