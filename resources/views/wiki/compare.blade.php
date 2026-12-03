@extends('wiki.layout', ['title' => __('wiki.compare').': '.$page->title])

@section('wiki')
<a href="{{ route('wiki.history', [$space, $page->slug]) }}" class="text-sm font-bold text-muted hover:text-ink">← {{ __('wiki.history') }}</a>
<h1 class="mt-2 text-3xl">{{ $page->title }}</h1>
<form method="GET" class="mt-4 flex flex-wrap items-end gap-2">
    <div><label class="label" for="c-from">{{ __('wiki.from') }}</label><select id="c-from" name="from" class="field min-h-10 w-auto">@foreach ($numbers as $n)<option value="{{ $n }}" @selected($n === $a->number)>v{{ $n }}</option>@endforeach</select></div>
    <div><label class="label" for="c-to">{{ __('wiki.to') }}</label><select id="c-to" name="to" class="field min-h-10 w-auto">@foreach ($numbers as $n)<option value="{{ $n }}" @selected($n === $b->number)>v{{ $n }}</option>@endforeach</select></div>
    <button class="btn btn-sm">{{ __('wiki.compare') }}</button>
</form>
<p class="mt-3 text-sm text-muted">
    <b class="text-ink">v{{ $a->number }}</b> · {{ $a->user?->name ?? '—' }} · {{ local_dt($a->created_at) }} &nbsp;→&nbsp;
    <b class="text-ink">v{{ $b->number }}</b> · {{ $b->user?->name ?? '—' }} · {{ local_dt($b->created_at) }}
</p>
@php($changes = collect($rows)->where(0, '!=', '=')->count())
<div class="card wiki-diff mt-4 overflow-x-auto !p-0 font-mono text-sm">
    @if (! $changes)
        <p class="p-5 font-sans text-muted">{{ __('wiki.no_differences') }}</p>
    @endif
    @foreach ($rows as [$op, $line])
        <div @class(['flex gap-3 px-4 py-0.5 whitespace-pre-wrap', 'add' => $op === '+', 'del' => $op === '-'])><span class="w-3 shrink-0 select-none text-muted">{{ $op === '=' ? '' : $op }}</span><span class="min-w-0 [overflow-wrap:anywhere]">{{ $line === '' ? ' ' : $line }}</span></div>
    @endforeach
</div>
@endsection
