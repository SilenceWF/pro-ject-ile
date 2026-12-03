<?php

namespace App\Http\Controllers;

use App\Exports\Table;
use App\Models\Task;
use App\Models\TimeEntry;
use App\Services\Audit;
use App\Services\TimeTracking;
use App\Support\Duration;
use App\Support\SystemCheck;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

/** Timer, manual time entries and the weekly sheet ("My time"). */
class TimeController extends Controller
{
    public function __construct(private TimeTracking $time) {}

    public function start(Request $request, Task $task)
    {
        abort_unless($this->time->canLog($task, $request->user()), 403);
        $this->time->start($task, $request->user());

        return $request->expectsJson() ? response()->json(['ok' => true]) : back()->with('status', __('ui.time.started', ['task' => $task->code()]));
    }

    public function stop(Request $request)
    {
        [$entry, $capped] = $this->time->stop($request->user());
        $message = ! $entry ? __('ui.time.no_timer')
            : ($capped ? __('ui.time.capped', ['hours' => setting('time.max_timer_hours', 12)]) : __('ui.time.stopped', ['time' => Duration::format($entry->minutes), 'task' => $entry->task_code]));

        return $request->expectsJson() ? response()->json(['ok' => (bool) $entry, 'message' => $message]) : back()->with('status', $message);
    }

    public function store(Request $request, Task $task)
    {
        abort_unless($this->time->canLog($task, $request->user()), 403);
        [$date, $minutes, $note] = $this->input($request);
        $this->time->add($task, $request->user(), $date, $minutes, $note, $request->user());

        return back()->with('status', __('ui.time.added', ['time' => Duration::format($minutes)]));
    }

    public function update(Request $request, TimeEntry $entry)
    {
        abort_unless($this->time->canChange($entry, $request->user()), 403);
        abort_if($entry->isRunning(), 422);
        [$date, $minutes, $note] = $this->input($request);
        $this->time->update($entry, $date, $minutes, $note, $request->user());

        return back()->with('status', __('ui.saved'));
    }

    public function destroy(Request $request, TimeEntry $entry)
    {
        abort_unless($this->time->canChange($entry, $request->user()), 403);
        $this->time->delete($entry, $request->user());

        return back()->with('status', __('ui.time.deleted'));
    }

    /** "My time": the week as a grid of tasks × days. */
    public function sheet(Request $request)
    {
        $user = $request->user();
        $monday = $this->monday($request);
        $days = collect(range(0, 6))->map(fn ($i) => $monday->copy()->addDays($i));

        $entries = TimeEntry::where('user_id', $user->id)->done()
            ->betweenDates($days->first()->toDateString(), $days->last()->toDateString())
            ->with('task.project')->get();

        $rows = $entries->groupBy(fn ($e) => $e->task_id ?? 'x'.$e->task_code)->map(function ($group) use ($user) {
            $e = $group->first();

            return [
                'task_id' => $e->task_id, 'code' => $e->task_code, 'title' => $e->task?->title ?? __('ui.time.deleted_task'),
                'project' => $e->task?->project?->title ?? '', 'url' => $e->task ? route('tasks.show', $e->task) : null,
                'editable' => $e->task !== null && $this->time->canLog($e->task, $user),
                'cells' => $group->groupBy(fn ($x) => $x->work_date->toDateString())->map(fn ($g) => (int) $g->sum('minutes')),
            ];
        })->sortBy('code', SORT_NATURAL)->values();

        // Tasks to add as new rows: open work assigned to me or my departments.
        $candidates = Task::forUser($user)->open()->with('project')
            ->whereHas('project', fn ($p) => $p->whereNull('archived_at'))
            ->orderBy('project_id')->orderBy('number')->limit(300)->get()
            ->filter(fn (Task $t) => $this->time->canLog($t, $user))
            ->map(fn (Task $t) => ['task_id' => $t->id, 'code' => $t->code(), 'title' => $t->title, 'project' => $t->project->title, 'url' => route('tasks.show', $t), 'editable' => true, 'cells' => (object) []])
            ->values();

        return view('time.index', [
            'monday' => $monday,
            'days' => $days->map(fn (Carbon $d) => [
                'date' => $d->toDateString(), 'label' => $d->locale(app()->getLocale())->translatedFormat('D d/m'),
                'locked' => TimeEntry::isLockedDate($d) && ! $user->isAdmin(), 'future' => $d->gt(today_local()), 'today' => $d->isSameDay(today_local()),
            ])->values(),
            'rows' => $rows,
            'candidates' => $candidates,
            'running' => $this->time->running($user),
            'enabled' => TimeTracking::enabled(),
        ]);
    }

    /** One cell of the weekly sheet. */
    public function cell(Request $request)
    {
        $data = $request->validate(['task_id' => 'required|integer|exists:tasks,id', 'date' => 'required|date_format:Y-m-d', 'duration' => 'nullable|string|max:20']);
        $task = Task::findOrFail($data['task_id']);
        abort_unless($this->time->canLog($task, $request->user()), 403);
        $minutes = blank($data['duration'] ?? null) ? 0 : Duration::parse($data['duration']);
        if ($minutes === null) {
            throw ValidationException::withMessages(['duration' => __('ui.time.invalid_duration')]);
        }
        $total = $this->time->setDayTotal($task, $request->user(), $data['date'], $minutes, $request->user());

        return response()->json(['minutes' => $total, 'text' => Duration::format($total, true)]);
    }

    public function export(Request $request, SystemCheck $system)
    {
        if ($missing = array_merge($system->missingFor('zip'), $system->missingFor('excel'))) {
            return back()->withErrors(['export' => __('admin.system.missing', ['ext' => implode(', ', $missing)])]);
        }
        $user = $request->user();
        $monday = $this->monday($request);
        $rows = TimeEntry::where('user_id', $user->id)->done()
            ->betweenDates($monday->toDateString(), $monday->copy()->addDays(6)->toDateString())
            ->with('project')->orderBy('work_date')->get()
            ->map(fn (TimeEntry $e) => [$e->work_date->format('d/m/Y'), $e->project->title, $e->task_code, round($e->minutes / 60, 2), Duration::format($e->minutes), (string) $e->note])->all();
        Audit::log('export.time_sheet', $user, ['week' => $monday->toDateString()]);

        return (new Table(__('ui.time.my_time')))
            ->sheet($monday->format('Y-m-d'), [__('ui.time.date'), __('ui.nav.projects'), __('ui.export.code'), __('ui.time.hours'), 'h:mm', __('ui.time.note')], $rows)
            ->download('time-'.$monday->format('Ymd').'.xlsx');
    }

    /** @return array{0: string, 1: int, 2: ?string} */
    private function input(Request $request): array
    {
        $data = $request->validate(['date' => 'required|date_format:Y-m-d', 'duration' => 'required|string|max:20', 'note' => 'nullable|string|max:255']);
        $minutes = Duration::parse($data['duration']);
        if (! $minutes) {
            throw ValidationException::withMessages(['duration' => __('ui.time.invalid_duration')]);
        }

        return [$data['date'], $minutes, $data['note'] ?? null];
    }

    private function monday(Request $request): Carbon
    {
        $week = (string) $request->query('week', '');
        try {
            $day = $week !== '' ? Carbon::parse($week, setting('timezone', 'Europe/Athens')) : today_local();
        } catch (\Throwable) {
            $day = today_local();
        }

        return $day->startOfWeek(Carbon::MONDAY)->startOfDay();
    }
}
