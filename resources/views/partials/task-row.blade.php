{{-- One task in a list. Expects $task (with project, status, assignee, department loaded); $showProject optional. --}}
@php($late = $task->isOverdue())
<a href="{{ route('tasks.show', $task) }}" class="group flex items-center gap-3 border-b border-line px-1 py-2.5 last:border-0 hover:bg-soft {{ $class ?? '' }}">
    <span class="size-2.5 shrink-0 rounded-full" style="background: {{ $task->status->color }}" title="{{ $task->status->label() }}"></span>
    <span class="min-w-0 flex-1">
        <span class="block truncate font-semibold group-hover:underline">{{ $task->title }}</span>
        <span class="flex flex-wrap items-center gap-x-3 text-[13px] text-muted">
            <span class="tabular-nums">{{ $task->code() }}</span>
            @if ($showProject ?? false)<span class="truncate">{{ $task->project->title }}</span>@endif
            @if ($task->department && ! $task->assignee)<span>{{ $task->department->label() }}</span>@endif
        </span>
    </span>
    @include('partials.priority', ['priority' => $task->priority, 'compact' => true])
    @if ($task->assignee)
        <span class="avatar" title="{{ $task->assignee->name }}">{{ $task->assignee->initials() }}</span>
    @endif
    <span @class(['w-20 shrink-0 text-end text-sm tabular-nums', 'late' => $late, 'text-muted' => ! $late])>{{ $task->due_date ? local_date($task->due_date, 'd/m') : '' }}</span>
</a>
