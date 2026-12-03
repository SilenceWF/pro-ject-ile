@extends('layouts.app', ['title' => __('ui.nav.my_work')])

@section('content')
<div class="flex flex-wrap items-end justify-between gap-4">
    <div>
        <p class="eyebrow">{{ local_date(today_local(), 'l d/m/Y') }}</p>
        <h1 class="mt-1 text-3xl sm:text-4xl">{{ __('ui.home.hello', ['name' => \Illuminate\Support\Str::before(auth()->user()->name, ' ')]) }}</h1>
        <p class="mt-2 max-w-2xl text-muted">{{ __('ui.home.lead') }}</p>
    </div>
    <div class="flex flex-wrap gap-2">
        @if (\App\Services\TimeTracking::enabled())
            <a href="{{ route('time.index') }}" class="btn">{!! icon_svg('timer', 'size-5') !!}{{ __('ui.time.my_time') }}</a>
        @endif
        @if (auth()->user()->canCreateProjects())
            <a href="{{ route('projects.create') }}" class="btn-primary">{!! icon_svg('plus', 'size-5') !!}{{ __('ui.project.new') }}</a>
        @endif
    </div>
</div>

<div class="mt-6 grid grid-cols-2 gap-3 sm:grid-cols-4">
    <div class="kpi"><b>{{ $kpis['open'] }}</b><span>{{ __('ui.home.kpi.open') }}</span></div>
    <div @class(['kpi', '[&_b]:text-bad' => $kpis['overdue'] > 0])><b>{{ $kpis['overdue'] }}</b><span>{{ __('ui.home.kpi.overdue') }}</span></div>
    <div class="kpi"><b>{{ $kpis['today'] }}</b><span>{{ __('ui.home.kpi.today') }}</span></div>
    <div @class(['kpi', '[&_b]:text-warn' => $kpis['blocked'] > 0])><b>{{ $kpis['blocked'] }}</b><span>{{ __('ui.home.kpi.blocked') }}</span></div>
</div>

<div class="mt-8 grid gap-8 lg:grid-cols-[minmax(0,1.4fr)_minmax(0,1fr)]">
    <section>
        <h2 class="text-xl">{{ __('ui.home.my_tasks') }}</h2>
        @if (collect($groups)->flatten()->isEmpty())
            <div class="mt-3 rounded-2xl border border-dashed border-line p-6 text-muted">{{ __('ui.home.no_tasks') }}</div>
        @else
            @foreach ($groups as $key => $tasks)
                @continue($tasks->isEmpty())
                <div class="card mt-3 !p-4" x-data="{ open: true }">
                    <button type="button" @click="open = !open" class="flex w-full items-center justify-between gap-2 text-start">
                        <h3 @class(['text-base', 'text-bad' => $key === 'overdue'])>{{ __('ui.home.groups.'.$key) }} <span class="text-muted">· {{ $tasks->count() }}</span></h3>
                        <span class="text-muted transition" :class="open || '-rotate-90'">{!! icon_svg('chevron-down', 'size-5') !!}</span>
                    </button>
                    <div x-show="open" x-collapse class="mt-2">
                        @foreach ($tasks as $task)
                            @include('partials.task-row', ['task' => $task, 'showProject' => true])
                        @endforeach
                    </div>
                </div>
            @endforeach
        @endif
    </section>

    <section>
        <div class="flex items-center justify-between">
            <h2 class="text-xl">{{ __('ui.home.my_projects') }}</h2>
            <a href="{{ route('projects.index') }}" class="text-sm font-bold underline">{{ __('ui.home.all_projects') }}</a>
        </div>
        <div class="mt-3 grid gap-3">
            @forelse ($projects as $project)
                @include('partials.project-card', ['project' => $project])
            @empty
                <div class="rounded-2xl border border-dashed border-line p-6 text-muted">{{ __('ui.home.no_projects') }}</div>
            @endforelse
        </div>
    </section>
</div>
@endsection
