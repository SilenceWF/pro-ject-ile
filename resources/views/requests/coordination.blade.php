@extends('layouts.app', ['title' => __('ui.request.coordination').' · '.$def->name()])

@section('content')
<div class="flex flex-wrap items-end justify-between gap-4">
    <div>
        <a href="{{ route('requests.index') }}" class="text-sm font-bold text-muted hover:text-ink">← {{ __('ui.nav.requests') }}</a>
        <h1 class="mt-2 text-3xl sm:text-4xl">{{ __('ui.request.coordination') }}: {{ $def->name() }}</h1>
        <p class="mt-2 max-w-3xl text-muted">{{ __('ui.request.coordination_lead') }}</p>
    </div>
    <div class="flex flex-wrap gap-2">
        <a href="{{ route('requests.excel', $process) }}" class="btn btn-sm">{!! icon_svg('file-spreadsheet', 'size-4') !!}Excel</a>
        <a href="{{ route('requests.create', $process) }}" class="btn-primary btn-sm">{!! icon_svg('plus', 'size-4') !!}{{ __('ui.request.new_title') }}</a>
    </div>
</div>

<div class="mt-6 grid grid-cols-2 gap-3 sm:grid-cols-4">
    <div @class(['kpi', '[&_b]:text-brand' => $kpis['new']])><b>{{ $kpis['new'] }}</b><span>{{ __('ui.request.kpi.new') }}</span></div>
    <div class="kpi"><b>{{ $kpis['active'] }}</b><span>{{ __('ui.request.kpi.active') }}</span></div>
    <div class="kpi"><b>{{ $kpis['open'] }}</b><span>{{ __('ui.request.kpi.open') }}</span></div>
    <div @class(['kpi', '[&_b]:text-bad' => $kpis['late']])><b>{{ $kpis['late'] }}</b><span>{{ __('ui.request.kpi.late') }}</span></div>
</div>

@if ($new->isNotEmpty())
    <section class="mt-8">
        <h2 class="text-xl">{{ __('ui.request.new_requests') }}</h2>
        <div class="mt-3 grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
            @foreach ($new as $p)
                <a href="{{ route('projects.show', [$p, 'view' => 'request']) }}" class="card-click block !p-5">
                    <div class="text-[13px] text-muted tabular-nums">{{ $p->key }} · {{ local_dt($p->created_at) }}</div>
                    <h3 class="mt-1 truncate text-lg">{{ $p->title }}</h3>
                    <div class="text-sm text-muted">{{ __('ui.request.by_short', ['name' => $p->requester?->name ?? '—']) }}</div>
                </a>
            @endforeach
        </div>
    </section>
@endif

@if ($blocked->isNotEmpty() || $attention->isNotEmpty())
    <section class="mt-8">
        <h2 class="text-xl">{{ __('ui.request.attention') }}</h2>
        <div class="mt-3 grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
            @foreach ($blocked as $t)
                <a href="{{ route('tasks.show', $t) }}" class="card-click block !border-bad/40 !p-4">
                    <div class="text-[13px] text-muted">{{ $t->project->key }} · {{ $t->department?->label() }}</div>
                    <div class="font-bold text-bad">{{ __('ui.status.blocked') }}: {{ $t->title }}</div>
                </a>
            @endforeach
            @foreach ($attention as $p)
                <a href="{{ route('projects.show', [$p, 'view' => 'request']) }}" class="card-click block !p-4">
                    <div class="text-[13px] text-muted">{{ $p->key }}</div>
                    <div class="font-bold">{{ $p->title }}</div>
                    <div class="text-sm text-warn">{{ $p->next_action ? __('ui.request.next_expired', ['text' => $p->next_action]) : __('ui.request.no_next') }}</div>
                </a>
            @endforeach
        </div>
    </section>
@endif

<section class="mt-8">
    <h2 class="text-xl">{{ __('ui.request.matrix') }}</h2>
    @if ($active->isEmpty())
        <div class="mt-3 rounded-2xl border border-dashed border-line p-6 text-muted">{{ __('ui.request.no_active') }}</div>
    @else
        <div class="card mt-3 overflow-x-auto !p-0">
            <table class="table-clean table-stack">
                <thead><tr>
                    <th>{{ __('ui.request.number') }}</th><th>{{ __('ui.request.stage') }}</th>
                    @foreach ($departments as $d)<th class="text-center">{{ $d->label() }}</th>@endforeach
                    <th>{{ __('ui.project.next_action') }}</th>
                </tr></thead>
                <tbody>
                @foreach ($active as $p)
                    <tr class="click" onclick="location.href='{{ route('projects.show', [$p, 'view' => 'request']) }}'">
                        <td data-l="{{ __('ui.request.number') }}"><a href="{{ route('projects.show', [$p, 'view' => 'request']) }}" class="font-bold hover:underline">{{ $p->title }}</a><div class="text-[13px] text-muted tabular-nums">{{ $p->key }}@if ($p->request_status === 'info') · <span class="text-warn">{{ __('ui.request.statuses.info') }}</span>@endif</div></td>
                        <td data-l="{{ __('ui.request.stage') }}" class="text-sm">{{ $def->stageIndex($p->stage_key) + 1 }}. {{ loc($def->stage($p->stage_key)['name'] ?? null) }}</td>
                        @foreach ($departments as $d)
                            @php($cell = $matrix[$p->id][$d->id])
                            <td data-l="{{ $d->label() }}" class="text-center">
                                @if ($cell === null)<span class="text-line">–</span>
                                @else<span @class(['inline-block min-w-8 rounded-lg px-2 py-0.5 font-bold tabular-nums', 'bg-bad text-white' => $cell['late'], 'bg-soft' => ! $cell['late'] && $cell['open'], 'text-ok' => ! $cell['open']])>{{ $cell['open'] ?: '✓' }}</span>@endif
                            </td>
                        @endforeach
                        <td data-l="{{ __('ui.project.next_action') }}" class="text-sm">
                            @if ($p->next_action){{ $p->next_action }}<br><span @class(['tabular-nums', 'late' => $p->next_action_due?->lt(today_local())])>{{ local_date($p->next_action_due) }}</span>@else<span class="text-muted">—</span>@endif
                        </td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
    @endif
</section>

<section class="mt-8">
    <h2 class="text-xl">{{ __('ui.request.open_tasks') }}</h2>
    <div class="mt-3 flex flex-wrap gap-2">
        <a href="{{ route('requests.coordination', $process) }}" class="{{ ! $dept ? 'chip-on' : 'chip' }}">{{ __('ui.filters.all_departments') }}</a>
        @foreach ($departments as $d)<a href="{{ route('requests.coordination', [$process, 'department' => $d->id]) }}" class="{{ (string) $dept === (string) $d->id ? 'chip-on' : 'chip' }}">{{ $d->label() }}</a>@endforeach
    </div>
    <div class="card mt-3 !p-3">
        @forelse ($open as $t)
            @include('partials.task-row', ['task' => $t, 'showProject' => true])
        @empty
            <p class="p-3 text-muted">{{ __('ui.request.no_open_tasks') }}</p>
        @endforelse
    </div>
</section>

@if ($archive->isNotEmpty())
    <details class="mt-8">
        <summary class="cursor-pointer text-xl font-extrabold">{{ __('ui.request.archive') }} · {{ $archive->count() }}</summary>
        <div class="card mt-3 overflow-x-auto !p-0">
            <table class="table-clean table-stack">
                <thead><tr><th>{{ __('ui.request.number') }}</th><th>{{ __('ui.request.status') }}</th><th>{{ __('ui.request.decision') }}</th><th></th></tr></thead>
                <tbody>@foreach ($archive as $p)
                    <tr>
                        <td data-l="{{ __('ui.request.number') }}"><a href="{{ route('projects.show', [$p, 'view' => 'request']) }}" class="font-bold hover:underline">{{ $p->key }} · {{ $p->title }}</a></td>
                        <td data-l="{{ __('ui.request.status') }}">@include('partials.request-status', ['status' => $p->request_status])</td>
                        <td data-l="{{ __('ui.request.decision') }}">{{ $p->decision ? loc($p->definition()->decision($p->decision)['label'] ?? $p->decision) : '' }}</td>
                        <td><a href="{{ route('requests.record', $p) }}" class="btn btn-sm">{!! icon_svg('file-text', 'size-4') !!}PDF</a></td>
                    </tr>
                @endforeach</tbody>
            </table>
        </div>
    </details>
@endif
@endsection
