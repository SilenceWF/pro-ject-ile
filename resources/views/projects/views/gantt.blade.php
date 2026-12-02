@php($dated = collect($ganttTasks)->where('has_dates', true)->values())
@php($undated = collect($ganttTasks)->where('has_dates', false)->count())
<div x-data="gantt(@js(['tasks' => $dated, 'updateUrl' => url('/tasks/__ID__'), 'editable' => $canEdit && ! $project->isArchived(), 'lang' => app()->getLocale()]))" class="card !p-3 sm:!p-4">
    <div class="flex flex-wrap items-center justify-between gap-2">
        <div class="flex gap-1" role="group" aria-label="{{ __('ui.gantt.scale') }}">
            @foreach (['Day' => 'day', 'Week' => 'week', 'Month' => 'month'] as $mode => $label)
                <button type="button" class="chip" :class="mode === '{{ $mode }}' && '!border-header !bg-header !text-white dark:!border-brand dark:!bg-brand dark:!text-on-brand'" @click="setMode('{{ $mode }}')">{{ __('ui.gantt.'.$label) }}</button>
            @endforeach
        </div>
        <button type="button" class="btn btn-sm" @click="today()">{!! icon_svg('crosshair', 'size-4') !!}{{ __('ui.gantt.today') }}</button>
    </div>
    @if ($dated->isEmpty())
        <div class="mt-4 rounded-2xl border border-dashed border-line p-8 text-center text-muted">{{ __('ui.gantt.empty') }}</div>
    @else
        <div class="gantt-host mt-3 overflow-hidden rounded-xl border border-line" x-ref="host"></div>
        <p class="mt-2 text-sm text-muted">{{ $canEdit ? __('ui.gantt.hint_edit') : __('ui.gantt.hint') }}</p>
    @endif
    @if ($undated)
        <p class="mt-1 text-sm text-muted">{{ trans_choice('ui.gantt.undated', $undated) }}</p>
    @endif
</div>
