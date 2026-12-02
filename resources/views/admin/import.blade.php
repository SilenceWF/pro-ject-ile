@extends('layouts.app', ['title' => __('admin.import.title')])

@section('content')
@include('admin._nav')
<a href="{{ route('admin.users.index') }}" class="text-sm font-bold text-muted hover:text-ink">← {{ __('admin.users.title') }}</a>
<h1 class="mt-2 text-3xl sm:text-4xl">{{ __('admin.import.title') }}</h1>
<p class="mt-2 max-w-3xl text-muted">{{ __('admin.import.lead') }}</p>

<div class="mt-6 grid gap-6 lg:grid-cols-[minmax(0,1fr)_minmax(0,1.2fr)]">
    <section class="card">
        <h2 class="text-lg">1. {{ __('admin.import.step_upload') }}</h2>
        <table class="table-clean mt-3 text-sm">
            <thead><tr><th>{{ __('admin.import.column') }}</th><th>{{ __('admin.import.meaning') }}</th></tr></thead>
            <tbody>
                @foreach (['name', 'email', 'role', 'departments', 'job_title'] as $col)
                    <tr><td><code class="font-bold">{{ $col }}</code></td><td class="text-muted">{{ __('admin.import.columns.'.$col) }}</td></tr>
                @endforeach
            </tbody>
        </table>
        <a href="{{ route('admin.import.template') }}" class="btn btn-sm mt-3">{!! icon_svg('download', 'size-4') !!}{{ __('admin.import.template') }}</a>
        <form method="POST" action="{{ route('admin.import.upload') }}" enctype="multipart/form-data" class="mt-4 flex flex-wrap gap-2">
            @csrf
            <input type="file" name="file" accept=".xlsx,.xls,.csv" required class="field max-w-xs py-2 text-sm">
            <button class="btn-primary btn-sm">{!! icon_svg('upload', 'size-4') !!}{{ __('admin.import.check') }}</button>
        </form>
    </section>

    <section class="card">
        <h2 class="text-lg">2. {{ __('admin.import.step_review') }}</h2>
        @if ($rows === null)
            <p class="mt-3 text-muted">{{ __('admin.import.nothing_yet') }}</p>
        @else
            <div class="mt-3 grid grid-cols-3 gap-2">
                <div class="kpi"><b>{{ count($rows) }}</b><span>{{ __('admin.import.rows') }}</span></div>
                <div class="kpi"><b>{{ count($preview['create']) }}</b><span>{{ __('admin.import.new') }}</span></div>
                <div class="kpi"><b>{{ count($preview['update']) }}</b><span>{{ __('admin.import.existing') }}</span></div>
            </div>
            @if ($errors_list)
                <div class="mt-4 rounded-xl bg-bad/10 p-3 text-sm text-bad">
                    <p class="font-bold">{{ __('admin.import.fix_first') }}</p>
                    <ul class="mt-1 list-disc ps-5">@foreach (array_slice($errors_list, 0, 50) as $e)<li>{{ $e }}</li>@endforeach</ul>
                </div>
            @else
                <div class="mt-4 max-h-80 overflow-auto rounded-xl border border-line">
                    <table class="table-clean text-sm">
                        <thead><tr><th>{{ __('admin.users.name') }}</th><th>Email</th><th>{{ __('admin.users.role') }}</th><th>{{ __('ui.project.departments') }}</th></tr></thead>
                        <tbody>@foreach ($rows as $r)
                            <tr><td>{{ $r['name'] }}</td><td class="text-muted">{{ $r['email'] }}</td><td>{{ $r['role'] ? __('ui.roles.'.$r['role']) : '—' }}</td><td>{{ implode(', ', array_map(fn ($k, $l) => $k.($l ? '*' : ''), array_keys($r['departments']), $r['departments'])) }}</td></tr>
                        @endforeach</tbody>
                    </table>
                </div>
                <form method="POST" action="{{ route('admin.import.apply') }}" class="mt-4">
                    @csrf<input type="hidden" name="token" value="{{ $token }}">
                    <button class="btn-primary">{!! icon_svg('check', 'size-5') !!}{{ __('admin.import.apply') }}</button>
                </form>
                <p class="hint">{{ __('admin.import.apply_hint') }}</p>
            @endif
        @endif
    </section>
</div>
@endsection
