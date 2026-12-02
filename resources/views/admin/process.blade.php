@extends('layouts.app', ['title' => $process->label()])

@section('content')
@include('admin._nav')
<a href="{{ route('admin.processes.index') }}" class="text-sm font-bold text-muted hover:text-ink">← {{ __('admin.processes.title') }}</a>
<div class="mt-2 flex flex-wrap items-end justify-between gap-3">
    <div>
        <h1 class="text-3xl sm:text-4xl">{{ $process->label() }}</h1>
        <p class="mt-1 text-sm text-muted">{{ $process->key }} · {{ __('admin.processes.version', ['v' => $process->currentVersion->version]) }} ·
            @foreach (['new', 'active', 'info', 'done', 'rejected'] as $s){{ __('ui.request.statuses.'.$s) }}: {{ $counts[$s] ?? 0 }}@if (! $loop->last), @endif @endforeach</p>
    </div>
    <div class="flex flex-wrap gap-2">
        <a href="{{ route('admin.processes.builder', $process) }}" class="btn-primary btn-sm">{!! icon_svg('workflow', 'size-4') !!}{{ __('admin.builder.open') }}</a>
        <a href="{{ route('requests.coordination', $process) }}" class="btn btn-sm">{!! icon_svg('layout-dashboard', 'size-4') !!}{{ __('ui.request.coordination') }}</a>
        <form method="POST" action="{{ route('admin.processes.toggle', $process) }}">@csrf<button class="btn btn-sm">{{ $process->is_active ? __('admin.processes.deactivate') : __('admin.processes.activate') }}</button></form>
    </div>
</div>

@if ($process->hasDraft())
    <a href="{{ route('admin.processes.builder', $process) }}" class="mt-5 flex flex-wrap items-center gap-3 rounded-2xl border border-brand/50 bg-brand/10 p-4 text-sm hover:border-brand">
        {!! icon_svg('pencil', 'size-5') !!}<span class="flex-1">{{ __('admin.builder.draft_banner', ['name' => $process->draftAuthor?->name ?? '—', 'time' => local_dt($process->draft_updated_at)]) }}</span>
        <b>{{ __('admin.builder.continue') }} →</b>
    </a>
@endif

<div class="mt-6 grid gap-6 lg:grid-cols-2">
    <form method="POST" action="{{ route('admin.processes.coordinators', $process) }}" class="card" x-data="{ q: '' }">
        @csrf
        <h2 class="text-xl">{{ __('admin.processes.coordinators') }}</h2>
        <p class="mt-1 text-sm text-muted">{{ __('admin.processes.coordinators_lead') }}</p>
        <input x-model="q" type="search" class="field mt-3 min-h-10 text-sm" placeholder="{{ __('admin.users.search') }}" aria-label="{{ __('admin.users.search') }}">
        <div class="mt-2 max-h-72 divide-y divide-line overflow-y-auto rounded-xl border border-line">
            @foreach ($users as $u)
                <label class="flex cursor-pointer items-center gap-3 px-3 py-2" x-show="!q || @js(mb_strtolower($u->name.' '.$u->email)).includes(q.toLowerCase())">
                    <input type="checkbox" name="users[]" value="{{ $u->id }}" class="size-4 accent-[var(--brand)]" @checked($process->coordinators->contains($u))>
                    <span>{{ $u->name }} <span class="text-sm text-muted">{{ $u->email }}</span></span>
                </label>
            @endforeach
        </div>
        <button class="btn-primary btn-sm mt-3">{{ __('ui.save') }}</button>
    </form>

    <form method="POST" action="{{ route('admin.processes.tasks', $process) }}" class="card">
        @csrf
        <h2 class="text-xl">{{ __('admin.processes.tasks') }}</h2>
        <p class="mt-1 text-sm text-muted">{{ __('admin.processes.tasks_lead') }}</p>
        <div class="mt-3 space-y-3">
            @foreach ($def->departments() as $d)
                <div>
                    <div class="flex items-center justify-between gap-2">
                        <label class="label !mb-1" for="t-{{ $d['key'] }}">{{ $departments[$d['key']]?->label() ?? $d['key'] }}</label>
                        <label class="flex items-center gap-1.5 text-sm text-muted"><input type="checkbox" name="default[]" value="{{ $d['key'] }}" class="accent-[var(--brand)]" @checked($d['default'])>{{ __('admin.processes.preselected') }}</label>
                    </div>
                    <textarea id="t-{{ $d['key'] }}" name="tasks[{{ $d['key'] }}]" rows="{{ max(2, count($d['tasks'])) }}" class="field py-2 text-sm">{{ collect($d['tasks'])->map(fn ($t) => ($t['el'] ?? reset($t)).(isset($t['en']) && isset($t['el']) ? ' | '.$t['en'] : ''))->implode("\n") }}</textarea>
                </div>
            @endforeach
        </div>
        <button class="btn-primary btn-sm mt-3">{{ __('admin.processes.save_version') }}</button>
    </form>

    <section class="card">
        <h2 class="text-xl">{{ __('admin.processes.definition') }}</h2>
        <p class="mt-1 text-sm text-muted">{{ __('admin.processes.definition_lead') }}</p>
        <dl class="mt-3 grid grid-cols-[auto_1fr] gap-x-4 gap-y-1 text-sm">
            <dt class="text-muted">{{ __('admin.processes.numbering') }}</dt><dd class="font-mono">{{ $def->d['numbering'] }}</dd>
            <dt class="text-muted">{{ __('admin.processes.fields') }}</dt><dd>{{ count($def->fields()) }} · {{ count($def->steps()) }} {{ __('admin.processes.steps') }}</dd>
            <dt class="text-muted">{{ __('ui.request.stages') }}</dt><dd>{{ collect($def->stages())->map(fn ($s) => loc($s['name']))->implode(' → ') }}</dd>
        </dl>
        <div class="mt-4 flex flex-wrap gap-2">
            <a href="{{ route('admin.processes.download', $process) }}" class="btn btn-sm">{!! icon_svg('download', 'size-4') !!}YAML</a>
            <form method="POST" action="{{ route('admin.processes.upload', $process) }}" enctype="multipart/form-data" class="flex flex-wrap gap-2">
                @csrf<input type="file" name="file" accept=".yaml,.yml" required class="field max-w-60 py-1.5 text-sm"><button class="btn btn-sm">{!! icon_svg('upload', 'size-4') !!}{{ __('admin.processes.upload') }}</button>
            </form>
        </div>
    </section>

    <section class="card">
        <h2 class="text-xl">{{ __('admin.processes.versions') }}</h2>
        <ul class="mt-3 divide-y divide-line text-sm">
            @foreach ($process->versions as $v)
                <li class="flex justify-between gap-3 py-2"><span><b>v{{ $v->version }}</b> · {{ $v->source === 'pack' ? __('admin.processes.from_pack') : __('admin.processes.from_admin', ['name' => $v->creator?->name ?? '—']) }}</span><span class="text-muted tabular-nums">{{ local_dt($v->created_at) }}</span></li>
            @endforeach
        </ul>
    </section>
</div>
@endsection
