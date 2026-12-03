{{-- A space: page tree on the side, the page in the middle. Child views fill @section('wiki'). --}}
@extends('layouts.app', ['title' => ($title ?? null) ? $title.' · '.$space->label() : $space->label()])

@section('content')
<div class="grid items-start gap-6 lg:grid-cols-[280px_minmax(0,1fr)]" x-data="{ tree: false }" @keydown.escape.window="tree = false">
    {{-- Tree --}}
    <div x-show="tree" x-cloak class="fixed inset-0 z-40 bg-black/40 lg:hidden" @click="tree = false"></div>
    <aside :class="tree ? 'fixed inset-y-0 start-0 z-50 w-[85vw] max-w-sm overflow-y-auto bg-surface p-4 shadow-2xl' : 'hidden'"
        class="lg:sticky lg:top-4 lg:block lg:max-h-[calc(100vh-2rem)] lg:overflow-y-auto" aria-label="{{ __('wiki.pages') }}">
        <a href="{{ $space->project_id ? route('projects.show', $space->project) : route('wiki.index') }}" class="text-sm font-bold text-muted hover:text-ink">← {{ $space->project_id ? __('ui.nav.projects') : __('wiki.title') }}</a>
        <div class="mt-3 flex items-center gap-2">
            <span class="size-3 shrink-0 rounded-full" style="background: {{ $space->color }}"></span>
            <a href="{{ route('wiki.space', $space) }}" class="truncate text-lg font-extrabold">{{ $space->label() }}</a>
        </div>
        <form method="GET" action="{{ route('wiki.search') }}" class="mt-3">
            <input type="hidden" name="space" value="{{ $space->key }}">
            <input name="q" class="field min-h-10 text-sm" placeholder="{{ __('wiki.search_space') }}" aria-label="{{ __('wiki.search_space') }}">
        </form>
        <nav class="mt-3" x-data="wikiTree(@js(['moveUrl' => route('wiki.move', [$space, '__SLUG__']), 'editable' => $canWrite, 'messages' => ['moved' => __('wiki.moved'), 'error' => __('wiki.error')]]))">
            @include('wiki.partials.tree', ['nodes' => $tree, 'parent' => null])
            @if (! $tree)<p class="px-2 text-sm text-muted">{{ __('wiki.no_pages') }}</p>@endif
        </nav>
        @if ($canWrite)
            <div class="mt-4 flex flex-col gap-1 border-t border-line pt-3 text-sm">
                <a href="{{ route('wiki.create', $space) }}" class="btn-primary btn-sm">{!! icon_svg('file-plus-2', 'size-4') !!}{{ __('wiki.new_page') }}</a>
                <a href="{{ route('wiki.trash', $space) }}" class="btn-ghost btn-sm justify-start">{!! icon_svg('trash-2', 'size-4') !!}{{ __('wiki.trash') }}</a>
            </div>
        @endif
        @if ($canManage && ! $space->project_id)
            <a href="{{ route('admin.wiki.edit', $space) }}" class="btn-ghost btn-sm mt-1 w-full justify-start">{!! icon_svg('settings', 'size-4') !!}{{ __('wiki.space_settings') }}</a>
        @endif
    </aside>

    <div class="min-w-0">
        <button type="button" class="btn btn-sm mb-4 lg:hidden" @click="tree = true">{!! icon_svg('panel-left', 'size-4') !!}{{ __('wiki.pages') }}</button>
        @yield('wiki')
    </div>
</div>
@endsection
