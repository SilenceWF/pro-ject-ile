@extends('wiki.layout', ['title' => $page->title.' · v'.$revision->number])

@section('wiki')
<a href="{{ route('wiki.history', [$space, $page->slug]) }}" class="text-sm font-bold text-muted hover:text-ink">← {{ __('wiki.history') }}</a>
<div class="mt-3 flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-brand/40 bg-brand/10 p-4">
    <p>{{ __('wiki.viewing_version', ['n' => $revision->number, 'name' => $revision->user?->name ?? '—', 'date' => local_dt($revision->created_at)]) }}</p>
    <div class="flex gap-2">
        @if ($revision->number > 1)<a href="{{ route('wiki.compare', [$space, $page->slug, 'from' => $revision->number - 1, 'to' => $revision->number]) }}" class="btn btn-sm">{{ __('wiki.changes_here') }}</a>@endif
        @if ($canWrite && $revision->number !== $page->revision)
            <form method="POST" action="{{ route('wiki.restore', [$space, $page->slug, $revision->number]) }}" onsubmit="return confirm(@js(__('wiki.confirm_restore', ['n' => $revision->number])))">@csrf
                <button class="btn-primary btn-sm">{!! icon_svg('undo-2', 'size-4') !!}{{ __('wiki.restore') }}</button></form>
        @endif
    </div>
</div>
<h1 class="mt-4 text-3xl sm:text-4xl">{{ $revision->title }}</h1>
<div class="card mt-5 sm:!p-8"><div class="wiki-prose">{!! $html !!}</div></div>
@endsection
