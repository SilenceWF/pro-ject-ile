@extends('layouts.app', ['title' => __('wiki.search')])

@section('content')
<a href="{{ $space ? route('wiki.space', $space) : route('wiki.index') }}" class="text-sm font-bold text-muted hover:text-ink">← {{ $space ? $space->label() : __('wiki.title') }}</a>
<h1 class="mt-2 text-3xl sm:text-4xl">{{ __('wiki.search') }}</h1>
<form method="GET" action="{{ route('wiki.search') }}" class="mt-4 flex max-w-2xl gap-2" role="search">
    @if ($space)<input type="hidden" name="space" value="{{ $space->key }}">@endif
    <input name="q" value="{{ $q }}" class="field" placeholder="{{ $space ? __('wiki.search_space') : __('wiki.search_all') }}" aria-label="{{ __('wiki.search') }}" minlength="2" required autofocus>
    <button class="btn-dark">{!! icon_svg('search', 'size-4') !!}{{ __('wiki.search') }}</button>
</form>
@if ($q !== '')
    <p class="mt-4 text-sm text-muted">{{ trans_choice('wiki.results', $results->count(), ['n' => $results->count(), 'q' => $q]) }}</p>
    <ul class="mt-3 max-w-3xl space-y-3">
        @foreach ($results as $r)
            <li class="card !p-4">
                <a href="{{ $r['page']->url() }}" class="text-lg font-bold hover:underline">{!! preg_replace('/('.preg_quote(e($q), '/').')/iu', '<mark class="rounded bg-brand/25 px-0.5 text-ink">$1</mark>', e($r['page']->title)) !!}</a>
                <div class="text-[13px] text-muted">{{ $r['page']->space->label() }} · {{ local_dt($r['page']->updated_at) }}</div>
                <p class="mt-1 text-sm">{!! preg_replace('/('.preg_quote(e($q), '/').')/iu', '<mark class="rounded bg-brand/25 px-0.5 text-ink">$1</mark>', e($r['excerpt'])) !!}</p>
            </li>
        @endforeach
    </ul>
@endif
@endsection
