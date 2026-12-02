@php($total = ($project->open_tasks_count ?? 0) + ($project->done_tasks_count ?? 0))
<a href="{{ route('projects.show', $project) }}" class="card-click block !p-5">
    <div class="flex items-start gap-3">
        <span class="mt-1 size-3 shrink-0 rounded-full" style="background: {{ $project->color }}"></span>
        <div class="min-w-0 flex-1">
            <div class="text-[13px] text-muted tabular-nums">{{ $project->key }} · {{ __('ui.project.statuses.'.$project->status) }}</div>
            <h3 class="mt-0.5 truncate text-lg">{{ $project->title }}</h3>
        </div>
        @if ($project->visibility === 'public')<span class="text-muted" title="{{ __('ui.project.visibility.public') }}">{!! icon_svg('globe', 'size-4') !!}</span>@endif
    </div>
    <div class="mt-3 flex flex-wrap gap-x-4 gap-y-1 text-sm text-muted">
        <span>{!! icon_svg('circle-dot', 'inline size-4 align-[-3px]') !!} {{ trans_choice('ui.project.open_tasks', $project->open_tasks_count ?? 0) }}</span>
        @if (($project->overdue_tasks_count ?? 0) > 0)
            <span class="late">{!! icon_svg('clock-alert', 'inline size-4 align-[-3px]') !!} {{ trans_choice('ui.project.overdue_tasks', $project->overdue_tasks_count) }}</span>
        @endif
        @if ($project->due_date)<span>{!! icon_svg('flag', 'inline size-4 align-[-3px]') !!} {{ local_date($project->due_date) }}</span>@endif
    </div>
    @if ($total > 0)
        <div class="mt-3 h-1.5 overflow-hidden rounded-full bg-line"><div class="h-full rounded-full bg-ok" style="width: {{ (int) round(($project->done_tasks_count ?? 0) * 100 / $total) }}%"></div></div>
    @endif
    @if ($project->next_action)
        <div class="mt-3 truncate text-sm"><span class="text-muted">{{ __('ui.project.next') }}:</span> {{ $project->next_action }}
            @if ($project->next_action_due)<span @class(['tabular-nums', 'late' => $project->next_action_due->lt(today_local())])>· {{ local_date($project->next_action_due, 'd/m') }}</span>@endif
        </div>
    @endif
</a>
