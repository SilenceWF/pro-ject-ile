<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Department;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;

/** Overview for admins and auditors: how much is open and late, per project and department. */
class DashboardController extends Controller
{
    public function index()
    {
        return view('admin.dashboard', $this->data());
    }

    public function data(): array
    {
        $projects = Project::query()->active()->whereIn('status', ['planned', 'active', 'on_hold'])
            ->with(['owner'])
            ->withCount([
                'tasks as open_tasks_count' => fn ($q) => $q->open(),
                'tasks as overdue_tasks_count' => fn ($q) => $q->overdue(),
                'tasks as blocked_tasks_count' => fn ($q) => $q->whereHas('status', fn ($s) => $s->where('category', 'blocked')),
            ])
            ->withSum(['timeEntries as month_minutes' => fn ($q) => $q->whereNotNull('minutes')->whereDate('work_date', '>=', today_local()->startOfMonth()->toDateString())], 'minutes')
            ->orderByDesc('overdue_tasks_count')->orderBy('title')->get();

        $departments = Department::orderBy('sort_order')->withCount('users')->get()->map(function (Department $d) {
            $base = Task::query()->open()->whereHas('project', fn ($p) => $p->active())
                ->where(fn ($q) => $q->where('department_id', $d->id)->orWhereHas('assignee.departments', fn ($x) => $x->where('departments.id', $d->id)));
            $d->open_count = (clone $base)->count();
            $d->overdue_count = (clone $base)->overdue()->count();

            return $d;
        });

        return [
            'projects' => $projects,
            'departments' => $departments,
            'kpis' => [
                'projects' => $projects->count(),
                'open' => Task::open()->whereHas('project', fn ($p) => $p->active())->count(),
                'overdue' => Task::overdue()->whereHas('project', fn ($p) => $p->active())->count(),
                'people' => User::where('is_active', true)->count(),
            ],
        ];
    }
}
