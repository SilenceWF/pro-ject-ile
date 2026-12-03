@extends('layouts.app', ['title' => __('wiki.title')])

@section('content')
<div class="flex flex-wrap items-end justify-between gap-4">
    <div>
        <h1 class="text-3xl sm:text-4xl">{{ __('wiki.title') }}</h1>
        <p class="mt-2 max-w-2xl text-muted">{{ __('wiki.lead') }}</p>
    </div>
    @if ($canCreate)<a href="{{ route('admin.wiki.index') }}" class="btn">{!! icon_svg('plus', 'size-4') !!}{{ __('wiki.admin.new') }}</a>@endif
</div>

<form method="GET" action="{{ route('wiki.search') }}" class="mt-6 flex max-w-2xl gap-2" role="search">
    <input name="q" class="field" placeholder="{{ __('wiki.search_all') }}" aria-label="{{ __('wiki.search_all') }}" minlength="2" required>
    <button class="btn-dark">{!! icon_svg('search', 'size-4') !!}{{ __('wiki.search') }}</button>
</form>

<div class="mt-8 grid gap-8 lg:grid-cols-[minmax(0,1.5fr)_minmax(0,1fr)]">
    <div class="space-y-8">
        <section>
            <h2 class="text-xl">{{ __('wiki.company_spaces') }}</h2>
            <div class="mt-3 grid gap-3 sm:grid-cols-2">
                @forelse ($company as $s)
                    <a href="{{ route('wiki.space', $s) }}" class="card-click block !p-4">
                        <div class="flex items-center gap-2"><span class="size-3 rounded-full" style="background: {{ $s->color }}"></span><h3 class="truncate text-lg">{{ $s->label() }}</h3></div>
                        @if ($s->description)<p class="mt-1 line-clamp-2 text-sm text-muted">{{ $s->description }}</p>@endif
                        <p class="mt-2 flex items-center gap-3 text-[13px] text-muted">
                            <span>{{ trans_choice('wiki.pages_count', $counts[$s->id] ?? 0, ['n' => $counts[$s->id] ?? 0]) }}</span>
                            <span>{!! icon_svg($s->visibility === 'company' ? 'building-2' : 'lock', 'inline size-3.5 align-[-2px]') !!} {{ __('wiki.visibility.'.$s->visibility) }}</span>
                        </p>
                    </a>
                @empty
                    <p class="rounded-2xl border border-dashed border-line p-5 text-sm text-muted sm:col-span-2">{{ __('wiki.no_spaces') }}</p>
                @endforelse
            </div>
        </section>
        @if ($projects->isNotEmpty())
            <section>
                <h2 class="text-xl">{{ __('wiki.project_spaces') }}</h2>
                <ul class="card mt-3 divide-y divide-line !py-1">
                    @foreach ($projects as $s)
                        <li><a href="{{ route('wiki.space', $s) }}" class="flex items-center justify-between gap-2 py-2.5 hover:underline">
                            <span class="flex min-w-0 items-center gap-2"><span class="size-2.5 shrink-0 rounded-full" style="background: {{ $s->color }}"></span><span class="truncate font-semibold">{{ $s->label() }}</span><span class="text-[13px] text-muted">{{ $s->project?->key }}</span></span>
                            <span class="shrink-0 text-[13px] text-muted">{{ trans_choice('wiki.pages_count', $counts[$s->id] ?? 0, ['n' => $counts[$s->id] ?? 0]) }}</span></a></li>
                    @endforeach
                </ul>
            </section>
        @endif
    </div>

    <section>
        <h2 class="text-xl">{{ __('wiki.recent') }}</h2>
        <ul class="card mt-3 divide-y divide-line !py-1">
            @forelse ($recent as $p)
                <li class="py-2.5">
                    <a href="{{ $p->url() }}" class="font-semibold hover:underline">{{ $p->title }}</a>
                    <div class="text-[13px] text-muted">{{ $p->space->label() }} · {{ $p->author?->name ?? '—' }} · {{ local_dt($p->updated_at) }}</div>
                </li>
            @empty
                <li class="py-3 text-sm text-muted">{{ __('wiki.no_pages') }}</li>
            @endforelse
        </ul>
    </section>
</div>
@endsection
