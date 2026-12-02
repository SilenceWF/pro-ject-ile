<?php

namespace App\Http\Controllers;

use App\Models\Project;
use App\Models\Task;
use Illuminate\Http\Request;

/** "My work": everything assigned to me or my departments, by when it is due. */
class HomeController extends Controller
{
    public function home(Request $request)
    {
        $user = $request->user();
        $today = today_local();

        $tasks = Task::query()->forUser($user)->open()
            ->whereHas('project', fn ($q) => $q->active()->visibleTo($user))
            ->with(['project', 'status', 'assignee', 'department'])
            ->orderByRaw('due_date is null')->orderBy('due_date')->orderBy('id')
            ->get();

        $groups = [
            'overdue' => $tasks->filter(fn (Task $t) => $t->due_date && $t->due_date->lt($today)),
            'today' => $tasks->filter(fn (Task $t) => $t->due_date && $t->due_date->isSameDay($today)),
            'week' => $tasks->filter(fn (Task $t) => $t->due_date && $t->due_date->gt($today) && $t->due_date->lte($today->copy()->addDays(7))),
            'later' => $tasks->filter(fn (Task $t) => $t->due_date && $t->due_date->gt($today->copy()->addDays(7))),
            'nodate' => $tasks->filter(fn (Task $t) => ! $t->due_date),
        ];

        $projects = Project::query()->active()->visibleTo($user)
            ->whereIn('status', ['planned', 'active', 'on_hold'])
            ->with(['owner', 'members'])->withCount([
                'tasks as open_tasks_count' => fn ($q) => $q->open(),
                'tasks as overdue_tasks_count' => fn ($q) => $q->overdue(),
            ])
            ->latest('updated_at')->limit(6)->get();

        return view('home', [
            'groups' => $groups,
            'projects' => $projects,
            'kpis' => [
                'open' => $tasks->count(),
                'overdue' => $groups['overdue']->count(),
                'today' => $groups['today']->count(),
                'blocked' => $tasks->filter(fn (Task $t) => $t->status->category === 'blocked')->count(),
            ],
        ]);
    }
}
