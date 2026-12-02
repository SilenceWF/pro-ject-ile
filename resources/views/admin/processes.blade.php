@extends('layouts.app', ['title' => __('admin.nav.processes')])

@section('content')
@include('admin._nav')
<div class="flex flex-wrap items-end justify-between gap-3">
    <div>
        <h1 class="text-3xl sm:text-4xl">{{ __('admin.processes.title') }}</h1>
        <p class="mt-2 max-w-3xl text-muted">{{ __('admin.processes.lead') }}</p>
    </div>
    <a href="{{ route('admin.processes.create') }}" class="btn-primary">{!! icon_svg('plus', 'size-4') !!}{{ __('admin.builder.new') }}</a>
</div>
<div class="mt-6 grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
    @forelse ($processes as $p)
        <a href="{{ route('admin.processes.show', $p) }}" class="card-click block">
            <div class="flex items-center justify-between gap-2 text-[13px] text-muted"><span>{{ $p->key }}@if ($p->currentVersion) · v{{ $p->currentVersion->version }}@endif</span>
                <span class="flex flex-wrap justify-end gap-1">
                    @if ($p->hasDraft())<span class="tag bg-brand/15">{{ $p->isPublished() ? __('admin.builder.has_draft') : __('admin.builder.unpublished') }}</span>@endif
                    @if ($p->isPublished())<span @class(['tag', 'bg-ok/15 text-ok' => $p->is_active])>{{ $p->is_active ? __('admin.processes.active') : __('admin.processes.inactive') }}</span>@endif
                </span></div>
            <h2 class="mt-1 text-lg">{{ $p->label() }}</h2>
            <p class="mt-1 text-sm text-muted">{{ __('admin.processes.coordinators') }}: {{ $p->coordinators->pluck('name')->implode(', ') ?: __('admin.processes.none_set') }}</p>
        </a>
    @empty
        <div class="rounded-2xl border border-dashed border-line p-6 text-muted sm:col-span-3">{{ __('admin.processes.none') }}</div>
    @endforelse
</div>
@endsection
