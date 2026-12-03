@extends('layouts.app', ['title' => __('admin.nav.dashboard')])

@section('content')
@include('admin._nav')
<div class="flex flex-wrap items-end justify-between gap-3">
    <h1 class="text-3xl sm:text-4xl">{{ __('admin.dashboard.title') }}</h1>
    <div class="flex flex-wrap gap-2">
        @if (auth()->user()->isAdmin())<a href="{{ route('admin.export.time') }}" class="btn btn-sm">{!! icon_svg('timer', 'size-4') !!}{{ __('ui.time.export_all') }}</a>@endif
        <a href="{{ route('admin.export.overview') }}" class="btn btn-sm">{!! icon_svg('file-spreadsheet', 'size-4') !!}{{ __('ui.export.excel') }}</a>
    </div>
</div>
<p class="mt-2 text-muted">{{ __('admin.dashboard.lead') }}</p>
@if (auth()->user()->isAdmin() && ($pending = \App\Models\EntraCandidate::pending()->count()))
    <a href="{{ route('admin.entra.pending') }}" class="mt-4 inline-flex items-center gap-2 rounded-xl bg-brand-soft px-4 py-2 font-bold">{!! icon_svg('user-plus', 'size-5') !!}{{ trans_choice('admin.entra.badge', $pending, ['count' => $pending]) }}</a>
@endif

<div class="mt-6 grid grid-cols-2 gap-3 sm:grid-cols-4">
    <div class="kpi"><b>{{ $kpis['projects'] }}</b><span>{{ __('admin.dashboard.kpi.projects') }}</span></div>
    <div class="kpi"><b>{{ $kpis['open'] }}</b><span>{{ __('admin.dashboard.kpi.open') }}</span></div>
    <div @class(['kpi', '[&_b]:text-bad' => $kpis['overdue'] > 0])><b>{{ $kpis['overdue'] }}</b><span>{{ __('admin.dashboard.kpi.overdue') }}</span></div>
    <div class="kpi"><b>{{ $kpis['people'] }}</b><span>{{ __('admin.dashboard.kpi.people') }}</span></div>
</div>

<section class="mt-8">
    <h2 class="text-xl">{{ __('admin.dashboard.projects') }}</h2>
    <div class="card mt-3 overflow-x-auto !p-0">
        <table class="table-clean table-stack">
            <thead><tr><th>{{ __('ui.project.fields.title') }}</th><th>{{ __('ui.project.fields.owner') }}</th><th class="text-center">{{ __('admin.dashboard.kpi.open') }}</th><th class="text-center">{{ __('admin.dashboard.kpi.overdue') }}</th><th class="text-center">{{ __('ui.status.blocked') }}</th><th class="text-end">{{ __('ui.time.month_hours') }}</th><th>{{ __('ui.project.next_action') }}</th></tr></thead>
            <tbody>
                @forelse ($projects as $p)
                    <tr class="click" onclick="location.href='{{ route('projects.show', $p) }}'">
                        <td data-l="{{ __('ui.project.fields.title') }}"><a href="{{ route('projects.show', $p) }}" class="font-bold hover:underline">{{ $p->title }}</a><div class="text-[13px] text-muted">{{ $p->key }} · {{ __('ui.project.statuses.'.$p->status) }}</div></td>
                        <td data-l="{{ __('ui.project.fields.owner') }}">{{ $p->owner?->name }}</td>
                        <td data-l="{{ __('admin.dashboard.kpi.open') }}" class="text-center tabular-nums">{{ $p->open_tasks_count }}</td>
                        <td data-l="{{ __('admin.dashboard.kpi.overdue') }}" class="text-center tabular-nums"><span @class(['inline-block min-w-8 rounded-lg px-2 py-0.5 font-bold', 'bg-bad text-white' => $p->overdue_tasks_count, 'text-ok' => ! $p->overdue_tasks_count])>{{ $p->overdue_tasks_count ?: '✓' }}</span></td>
                        <td data-l="{{ __('ui.status.blocked') }}" class="text-center tabular-nums">{{ $p->blocked_tasks_count ?: '' }}</td>
                        <td data-l="{{ __('ui.time.month_hours') }}" class="text-end tabular-nums">{{ \App\Support\Duration::format((int) $p->month_minutes, true) }}</td>
                        <td data-l="{{ __('ui.project.next_action') }}">
                            @if ($p->next_action){{ $p->next_action }} <span @class(['text-sm tabular-nums', 'late' => $p->next_action_due?->lt(today_local())])>{{ $p->next_action_due ? '· '.local_date($p->next_action_due, 'd/m') : '' }}</span>
                            @else<span class="text-sm text-warn">{{ __('admin.dashboard.no_next') }}</span>@endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="text-muted">{{ __('ui.project.none_yet') }}</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</section>

<section class="mt-8">
    <h2 class="text-xl">{{ __('admin.dashboard.departments') }}</h2>
    <div class="mt-3 grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
        @foreach ($departments as $d)
            <div class="card !p-4">
                <div class="flex items-center gap-2"><span class="size-3 rounded-full" style="background: {{ $d->color }}"></span><h3 class="truncate text-base">{{ $d->label() }}</h3></div>
                <div class="mt-2 flex gap-4 text-sm text-muted">
                    <span>{{ trans_choice('ui.project.people_count', $d->users_count) }}</span>
                    <span>{{ trans_choice('ui.project.open_tasks', $d->open_count) }}</span>
                    @if ($d->overdue_count)<span class="late">{{ trans_choice('ui.project.overdue_tasks', $d->overdue_count) }}</span>@endif
                </div>
            </div>
        @endforeach
    </div>
</section>
@endsection
