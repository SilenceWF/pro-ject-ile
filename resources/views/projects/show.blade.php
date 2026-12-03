@extends('layouts.app', ['title' => $project->title])

@section('content')
@php
    $icons = ['request' => 'file-text', 'list' => 'list', 'board' => 'square-kanban', 'gantt' => 'chart-gantt', 'calendar' => 'calendar-days', 'activity' => 'history', 'time' => 'timer', 'wiki' => 'book-open'];
    $tabs = array_intersect_key($icons, array_flip($views));
    $isRequester = $role === 'requester';
    $canPlan = $project->isRequest() ? $canManage : $canEdit;
    $keep = array_filter(['q' => $filters['q'] ?: null, 'assignee' => $filters['assignee'], 'department' => $filters['department'], 'priority' => $filters['priority'], 'done' => $filters['show_done'] ? 1 : null]);
@endphp
<div x-data="{ panel: false }" @keydown.escape.window="panel = false">
    {{-- Header --}}
    <div class="flex flex-wrap items-start justify-between gap-4">
        <div class="min-w-0">
            <div class="flex flex-wrap items-center gap-2 text-sm text-muted">
                <span class="size-3 rounded-full" style="background: {{ $project->color }}"></span>
                <span class="font-bold tabular-nums">{{ $project->key }}</span>
                @unless ($project->isRequest())<span class="tag">{{ __('ui.project.statuses.'.$project->status) }}</span>@endunless
                @if ($project->isRequest())@include('partials.request-status', ['status' => $project->request_status])@endif
                @if ($project->isArchived())<span class="tag bg-warn/15 text-warn">{{ __('ui.project.archived_badge') }}</span>@endif
                <span class="tag">{!! icon_svg($project->visibility === 'public' ? 'globe' : 'lock', 'size-3') !!}{{ __('ui.project.visibility.'.$project->visibility) }}</span>
            </div>
            <h1 class="mt-1 text-3xl sm:text-4xl">{{ $project->title }}</h1>
            <div class="mt-2 flex flex-wrap gap-x-5 gap-y-1 text-sm text-muted">
                @if ($project->owner)<span>{!! icon_svg('user-round', 'inline size-4 align-[-3px]') !!} {{ $project->owner->name }}</span>@endif
                @if ($project->start_date || $project->due_date)<span>{!! icon_svg('calendar', 'inline size-4 align-[-3px]') !!} {{ local_date($project->start_date) }} → {{ local_date($project->due_date) }}</span>@endif
                <span>{!! icon_svg('circle-check', 'inline size-4 align-[-3px]') !!} {{ __('ui.project.progress', $progress) }}</span>
            </div>
        </div>
        <div class="flex flex-wrap gap-2">
            @unless ($isRequester)
            <div class="relative" x-data="{ open: false }" @click.outside="open = false">
                <button type="button" class="btn" @click="open = !open" :aria-expanded="open" title="{{ __('ui.export.title') }}">{!! icon_svg('download', 'size-4') !!}<span class="sr-only">{{ __('ui.export.title') }}</span></button>
                <div x-show="open" x-cloak class="absolute end-0 z-30 mt-2 w-56 rounded-xl border border-line bg-surface p-1.5 shadow-xl">
                    <a href="{{ route('projects.export.excel', $project) }}" class="flex items-center gap-2 rounded-lg px-3 py-2 font-semibold hover:bg-soft">{!! icon_svg('file-spreadsheet', 'size-4') !!}{{ __('ui.export.excel') }}</a>
                    <a href="{{ route('projects.export.pdf', $project) }}" class="flex items-center gap-2 rounded-lg px-3 py-2 font-semibold hover:bg-soft">{!! icon_svg('file-text', 'size-4') !!}{{ __('ui.export.pdf') }}</a>
                </div>
            </div>
            @endunless
            <button type="button" class="btn" @click="panel = true">{!! icon_svg('users-round', 'size-4') !!}{{ __('ui.project.team_files') }}</button>
            @if ($canManage)
                <a href="{{ route('projects.edit', $project) }}" class="btn">{!! icon_svg('pencil', 'size-4') !!}<span class="sr-only sm:not-sr-only">{{ __('ui.edit') }}</span></a>
                <form method="POST" action="{{ route('projects.archive', $project) }}" onsubmit="return confirm(@js($project->isArchived() ? __('ui.project.confirm_restore') : __('ui.project.confirm_archive')))">
                    @csrf
                    <button class="btn" title="{{ $project->isArchived() ? __('ui.project.restore') : __('ui.project.archive') }}">{!! icon_svg($project->isArchived() ? 'archive-restore' : 'archive', 'size-4') !!}<span class="sr-only">{{ $project->isArchived() ? __('ui.project.restore') : __('ui.project.archive') }}</span></button>
                </form>
            @endif
        </div>
    </div>

    <div class="mt-4 h-1.5 overflow-hidden rounded-full bg-line"><div class="h-full rounded-full bg-ok" style="width: {{ $progress['percent'] }}%"></div></div>

    {{-- Next action --}}
    @unless ($isRequester && ! $project->next_action)
    <form method="POST" action="{{ route('projects.next', $project) }}" class="mt-5 grid items-end gap-3 rounded-2xl bg-soft p-4 sm:grid-cols-[minmax(0,1fr)_11rem_auto]">
        @csrf @method('PATCH')
        <div>
            <label class="label" for="next_action">{{ __('ui.project.next_action') }}</label>
            <input class="field" id="next_action" name="next_action" value="{{ $project->next_action }}" placeholder="{{ __('ui.project.next_placeholder') }}" @disabled(! $canPlan) maxlength="255">
        </div>
        <div>
            <label class="label" for="next_action_due">{{ __('ui.project.until') }}</label>
            <input @class(['field', '!border-bad' => $project->next_action_due && $project->next_action_due->lt(today_local())]) type="date" id="next_action_due" name="next_action_due" value="{{ $project->next_action_due?->format('Y-m-d') }}" @disabled(! $canPlan)>
        </div>
        @if ($canPlan)<button class="btn-dark">{{ __('ui.save') }}</button>@endif
    </form>
    @endunless

    {{-- View tabs --}}
    <div class="mt-6 flex flex-wrap items-center justify-between gap-3 border-b border-line">
        <nav class="-mb-px flex gap-1 overflow-x-auto" aria-label="{{ __('ui.project.views_label') }}">
            @foreach ($tabs as $v => $icon)
                <a href="{{ route('projects.show', [$project] + ['view' => $v] + $keep) }}" @class(['flex flex-none items-center gap-1.5 border-b-[3px] px-3 py-2.5 text-[15px] font-bold', 'border-brand text-ink' => $view === $v, 'border-transparent text-muted hover:text-ink' => $view !== $v]) @if ($view === $v) aria-current="page" @endif>
                    {!! icon_svg($icon, 'size-4') !!}{{ __('ui.project.views.'.$v) }}
                </a>
            @endforeach
        </nav>
    </div>

    @if (in_array($view, ['list', 'board', 'gantt', 'calendar'], true))
        @include('projects.partials.filters')
    @endif

    <div class="mt-4">
        @include('projects.views.'.$view)
    </div>

    {{-- Team, files and discussion --}}
    <div x-show="panel" x-cloak class="fixed inset-0 z-40 bg-black/40" x-transition.opacity @click="panel = false"></div>
    <aside x-show="panel" x-cloak x-transition:enter="transition duration-200" x-transition:enter-start="translate-x-full" x-transition:leave="transition duration-150" x-transition:leave-end="translate-x-full"
        class="fixed inset-y-0 end-0 z-50 w-full max-w-lg overflow-y-auto border-s border-line bg-surface p-5 shadow-2xl sm:p-6" role="dialog" aria-modal="true" aria-label="{{ __('ui.project.team_files') }}">
        @include('projects.partials.panel')
    </aside>
</div>
@endsection
