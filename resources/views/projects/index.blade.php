@extends('layouts.app', ['title' => __('ui.nav.projects')])

@section('content')
<div class="flex flex-wrap items-end justify-between gap-4">
    <div>
        <h1 class="text-3xl sm:text-4xl">{{ __('ui.nav.projects') }}</h1>
        <p class="mt-2 text-muted">{{ __('ui.project.index_lead') }}</p>
    </div>
    @if (auth()->user()->canCreateProjects())
        <a href="{{ route('projects.create') }}" class="btn-primary">{!! icon_svg('plus', 'size-5') !!}{{ __('ui.project.new') }}</a>
    @endif
</div>

<form method="GET" class="mt-6 flex flex-wrap items-center gap-2">
    <div class="relative min-w-60 flex-1 sm:max-w-sm">
        <span class="pointer-events-none absolute start-3 top-1/2 -translate-y-1/2 text-muted">{!! icon_svg('search', 'size-4') !!}</span>
        <input type="search" name="q" value="{{ $q }}" class="field ps-9" placeholder="{{ __('ui.project.search') }}" aria-label="{{ __('ui.project.search') }}">
    </div>
    <input type="hidden" name="scope" value="{{ $scope }}">
    <a href="{{ route('projects.index', array_filter(['q' => $q])) }}" class="{{ $scope === 'active' ? 'chip-on' : 'chip' }}">{{ __('ui.project.scope.active') }}</a>
    <a href="{{ route('projects.index', array_filter(['q' => $q, 'scope' => 'archived'])) }}" class="{{ $scope === 'archived' ? 'chip-on' : 'chip' }}">{{ __('ui.project.scope.archived') }}</a>
</form>

@if ($projects->isEmpty())
    <div class="mt-6 rounded-2xl border border-dashed border-line p-8 text-center text-muted">
        {{ $q !== '' ? __('ui.project.none_found') : __('ui.project.none_yet') }}
    </div>
@else
    <div class="mt-6 grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
        @foreach ($projects as $project)
            @include('partials.project-card', ['project' => $project])
        @endforeach
    </div>
@endif
@endsection
