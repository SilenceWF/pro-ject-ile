@extends('wiki.layout', ['title' => __('wiki.history').': '.$page->title])

@section('wiki')
<a href="{{ $page->url() }}" class="text-sm font-bold text-muted hover:text-ink">← {{ $page->title }}</a>
<h1 class="mt-2 text-3xl">{{ __('wiki.history') }}</h1>
<form method="GET" action="{{ route('wiki.compare', [$space, $page->slug]) }}" class="card mt-5 !p-0" x-data="{ from: {{ max(1, $page->revision - 1) }}, to: {{ $page->revision }} }">
    <table class="table-clean table-stack">
        <thead><tr><th class="w-24">{{ __('wiki.compare') }}</th><th>{{ __('wiki.version') }}</th><th>{{ __('wiki.who') }}</th><th>{{ __('wiki.summary') }}</th><th></th></tr></thead>
        <tbody>
            @foreach ($revisions as $r)
                <tr>
                    <td data-l="{{ __('wiki.compare') }}" class="whitespace-nowrap">
                        <input type="radio" name="from" value="{{ $r->number }}" x-model.number="from" class="size-4 accent-[var(--brand)]" aria-label="{{ __('wiki.from_version', ['n' => $r->number]) }}">
                        <input type="radio" name="to" value="{{ $r->number }}" x-model.number="to" class="ms-2 size-4 accent-[var(--brand)]" aria-label="{{ __('wiki.to_version', ['n' => $r->number]) }}">
                    </td>
                    <td data-l="{{ __('wiki.version') }}"><a href="{{ route('wiki.revision', [$space, $page->slug, $r->number]) }}" class="font-bold hover:underline">v{{ $r->number }}</a>
                        @if ($r->number === $page->revision)<span class="tag ms-1 bg-ok/15 text-ok">{{ __('wiki.current') }}</span>@endif
                        <div class="text-[13px] text-muted tabular-nums">{{ local_dt($r->created_at) }}</div></td>
                    <td data-l="{{ __('wiki.who') }}">{{ $r->user?->name ?? '—' }}</td>
                    <td data-l="{{ __('wiki.summary') }}" class="text-sm">{{ $r->summary }}</td>
                    <td class="text-end">
                        @if ($canWrite && $r->number !== $page->revision)
                            <button form="restore-{{ $r->number }}" class="btn btn-sm">{!! icon_svg('undo-2', 'size-4') !!}{{ __('wiki.restore') }}</button>
                        @endif
                    </td>
                </tr>
            @endforeach
        </tbody>
    </table>
    @if ($revisions->count() > 1)
        <div class="border-t border-line p-4"><button class="btn-dark btn-sm" :disabled="from === to">{!! icon_svg('git-compare', 'size-4') !!}{{ __('wiki.compare_selected') }}</button></div>
    @endif
</form>
@foreach ($revisions as $r)
    @if ($canWrite && $r->number !== $page->revision)
        <form id="restore-{{ $r->number }}" method="POST" action="{{ route('wiki.restore', [$space, $page->slug, $r->number]) }}" onsubmit="return confirm(@js(__('wiki.confirm_restore', ['n' => $r->number])))">@csrf</form>
    @endif
@endforeach
@endsection
