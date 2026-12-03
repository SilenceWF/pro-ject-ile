@php($late = $task->isOverdue())
<tr @class(['opacity-60' => $task->isDone()])>
    <td data-l="{{ __('ui.task.fields.title') }}" class="min-w-64">
        <div @class(['flex items-start gap-2', 'ps-6' => $depth > 0])>
            @if ($depth > 0)<span class="mt-0.5 text-muted">{!! icon_svg('corner-down-right', 'size-4') !!}</span>@endif
            <div class="min-w-0">
                <a href="{{ route('tasks.show', $task) }}" @class(['font-semibold hover:underline', 'line-through' => $task->isDone()])>{{ $task->title }}</a>
                <div class="flex flex-wrap items-center gap-x-3 text-[13px] text-muted">
                    <span class="tabular-nums">{{ $project->key }}-{{ $task->number }}</span>
                    @if ($task->subtasks_count)<span title="{{ __('ui.task.subtasks') }}">{!! icon_svg('list-tree', 'inline size-3.5 align-[-2px]') !!} {{ $task->subtasks_count }}</span>@endif
                    @if ($task->checklist_count)<span title="{{ __('ui.task.checklist') }}">{!! icon_svg('list-checks', 'inline size-3.5 align-[-2px]') !!} {{ $task->checklist_done_count }}/{{ $task->checklist_count }}</span>@endif
                    @if ($task->comments_count)<span>{!! icon_svg('message-square', 'inline size-3.5 align-[-2px]') !!} {{ $task->comments_count }}</span>@endif
                    @if ($task->attachments_count)<span>{!! icon_svg('paperclip', 'inline size-3.5 align-[-2px]') !!} {{ $task->attachments_count }}</span>@endif
                    @if ($task->spent_minutes)<span @class(['tabular-nums', 'font-semibold text-bad' => $task->estimate_hours !== null && $task->spent_minutes > $task->estimate_hours * 60]) title="{{ __('ui.time.title') }}">{!! icon_svg('timer', 'inline size-3.5 align-[-2px]') !!} {{ \App\Support\Duration::format((int) $task->spent_minutes) }}@if ($task->estimate_hours !== null) / {{ \App\Support\Duration::format((int) round($task->estimate_hours * 60)) }}@endif</span>@endif
                    @if ($task->dependencies->isNotEmpty())<span title="{{ __('ui.task.depends_on') }}">{!! icon_svg('link', 'inline size-3.5 align-[-2px]') !!} {{ $task->dependencies->map(fn ($d) => '#'.$d->number)->implode(' ') }}</span>@endif
                </div>
            </div>
        </div>
    </td>
    <td data-l="{{ __('ui.task.fields.status_id') }}">
        @if ($task->canUpdate(auth()->user()))
            <select class="field min-h-9 !w-auto py-0 text-sm font-semibold" aria-label="{{ __('ui.task.fields.status_id') }}"
                x-data @change="patchTask(@js(route('tasks.update', $task)), { status_id: $event.target.value }, true)">
                @foreach ($statuses as $s)<option value="{{ $s->id }}" @selected($s->id === $task->status_id)>{{ $s->label() }}</option>@endforeach
            </select>
        @else
            <span class="inline-flex items-center gap-1.5 text-sm font-semibold"><span class="size-2.5 rounded-full" style="background: {{ $task->status->color }}"></span>{{ $task->status->label() }}</span>
        @endif
    </td>
    <td data-l="{{ __('ui.task.fields.assignee_id') }}">
        @if ($task->assignee)
            <span class="inline-flex items-center gap-2"><span class="avatar">{{ $task->assignee->initials() }}</span><span class="text-sm">{{ $task->assignee->name }}</span></span>
        @elseif ($task->department)
            <span class="tag" style="background: {{ $task->department->color }}; color: {{ $task->department->textColor() }}">{{ $task->department->label() }}</span>
        @endif
    </td>
    <td data-l="{{ __('ui.task.fields.priority') }}">@include('partials.priority', ['priority' => $task->priority, 'compact' => true])</td>
    <td data-l="{{ __('ui.task.fields.due_date') }}" @class(['whitespace-nowrap tabular-nums', 'late' => $late])>{{ $task->due_date ? local_date($task->due_date) : '' }}</td>
</tr>
