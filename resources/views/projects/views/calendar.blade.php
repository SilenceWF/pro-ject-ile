@php($keepCal = array_filter(['q' => $filters['q'] ?: null, 'assignee' => $filters['assignee'], 'department' => $filters['department'], 'priority' => $filters['priority']]))
<div class="card !p-3 sm:!p-4">
    <div class="flex flex-wrap items-center justify-between gap-2">
        <h2 class="text-xl capitalize">{{ $month->locale(app()->getLocale())->translatedFormat('F Y') }}</h2>
        <div class="flex gap-1">
            <a class="icon-btn border border-line" href="{{ route('projects.show', [$project, 'view' => 'calendar', 'month' => $month->copy()->subMonth()->format('Y-m')] + $keepCal) }}" aria-label="{{ __('ui.calendar.prev') }}">{!! icon_svg('chevron-left', 'size-4') !!}</a>
            <a class="btn btn-sm" href="{{ route('projects.show', [$project, 'view' => 'calendar'] + $keepCal) }}">{{ __('ui.gantt.today') }}</a>
            <a class="icon-btn border border-line" href="{{ route('projects.show', [$project, 'view' => 'calendar', 'month' => $month->copy()->addMonth()->format('Y-m')] + $keepCal) }}" aria-label="{{ __('ui.calendar.next') }}">{!! icon_svg('chevron-right', 'size-4') !!}</a>
        </div>
    </div>
    <div class="mt-3 grid grid-cols-7 gap-px overflow-hidden rounded-xl border border-line bg-line text-sm">
        @foreach (range(0, 6) as $i)
            <div class="bg-soft px-2 py-1.5 text-center text-xs font-bold text-muted">{{ today_local()->startOfWeek()->addDays($i)->locale(app()->getLocale())->translatedFormat('D') }}</div>
        @endforeach
        @foreach ($days as $day)
            @php($isToday = $day['date']->isSameDay(today_local()))
            <div @class(['min-h-24 bg-surface p-1.5 sm:min-h-28', 'opacity-50' => ! $day['date']->isSameMonth($month)])>
                <div @class(['mb-1 inline-flex size-6 items-center justify-center rounded-full text-xs font-bold tabular-nums', 'bg-brand text-on-brand' => $isToday, 'text-muted' => ! $isToday])>{{ $day['date']->day }}</div>
                <div class="space-y-1">
                    @foreach ($day['tasks']->take(4) as $task)
                        <a href="{{ route('tasks.show', $task) }}" @class(['block truncate rounded-md px-1.5 py-0.5 text-xs font-semibold hover:underline', 'line-through opacity-60' => $task->isDone(), 'bg-bad/15 text-bad' => $task->isOverdue(), 'bg-soft' => ! $task->isOverdue()])
                            style="border-inline-start: 3px solid {{ $task->status->color }}" title="{{ $task->title }}">{{ $task->title }}</a>
                    @endforeach
                    @if ($day['tasks']->count() > 4)<span class="block px-1 text-xs text-muted">+{{ $day['tasks']->count() - 4 }}</span>@endif
                </div>
            </div>
        @endforeach
    </div>
    @if ($undated)<p class="mt-2 text-sm text-muted">{{ trans_choice('ui.gantt.undated', $undated) }}</p>@endif
</div>
