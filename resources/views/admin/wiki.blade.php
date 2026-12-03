@extends('layouts.app', ['title' => __('wiki.admin.title')])

@section('content')
@include('admin._nav')
<h1 class="text-3xl sm:text-4xl">{{ __('wiki.admin.title') }}</h1>
<p class="mt-2 max-w-3xl text-muted">{{ __('wiki.admin.lead') }}</p>

<div class="mt-6 grid items-start gap-6 lg:grid-cols-[minmax(0,1.4fr)_minmax(0,1fr)]">
    <section class="card !p-0">
        <table class="table-clean table-stack">
            <thead><tr><th>{{ __('wiki.admin.space') }}</th><th>{{ __('wiki.admin.visibility') }}</th><th class="text-center">{{ __('wiki.pages') }}</th><th>{{ __('wiki.admin.members') }}</th></tr></thead>
            <tbody>
                @forelse ($spaces as $s)
                    <tr class="click" onclick="location.href='{{ route('admin.wiki.edit', $s) }}'">
                        <td data-l="{{ __('wiki.admin.space') }}"><a href="{{ route('admin.wiki.edit', $s) }}" class="flex items-center gap-2 font-bold hover:underline"><span class="size-2.5 rounded-full" style="background: {{ $s->color }}"></span>{{ $s->label() }}</a><div class="text-[13px] text-muted">{{ $s->key }}</div></td>
                        <td data-l="{{ __('wiki.admin.visibility') }}">{{ __('wiki.visibility.'.$s->visibility) }}</td>
                        <td data-l="{{ __('wiki.pages') }}" class="text-center tabular-nums">{{ $s->pages_count }}</td>
                        <td data-l="{{ __('wiki.admin.members') }}" class="text-sm">{{ trans_choice('wiki.admin.editors_count', $s->members->where('role', 'editor')->count(), ['n' => $s->members->where('role', 'editor')->count()]) }}</td>
                    </tr>
                @empty
                    <tr><td colspan="4" class="text-muted">{{ __('wiki.no_spaces') }}</td></tr>
                @endforelse
            </tbody>
        </table>
        @if ($projectSpaces->isNotEmpty())
            <p class="border-t border-line px-5 py-3 text-sm text-muted">{{ __('wiki.admin.project_spaces', ['n' => $projectSpaces->count(), 'pages' => $projectSpaces->sum('pages_count')]) }}</p>
        @endif
    </section>

    <form method="POST" action="{{ route('admin.wiki.store') }}" class="card space-y-4">
        @csrf
        <h2 class="text-xl">{{ __('wiki.admin.new') }}</h2>
        @include('admin.partials.wiki-space-fields', ['space' => null])
        <button class="btn-primary">{!! icon_svg('plus', 'size-4') !!}{{ __('wiki.admin.create') }}</button>
    </form>
</div>
@endsection
