@extends('wiki.layout', ['title' => $page?->title])

@section('wiki')
@if (! $page)
    <div class="rounded-2xl border border-dashed border-line p-8 text-center">
        <span class="mx-auto flex size-12 items-center justify-center rounded-2xl bg-soft">{!! icon_svg('book-open', 'size-6') !!}</span>
        <h1 class="mt-3 text-2xl">{{ $space->label() }}</h1>
        <p class="mt-1 text-muted">{{ $space->description ?: __('wiki.empty_space') }}</p>
        @if ($canWrite)<a href="{{ route('wiki.create', $space) }}" class="btn-primary mt-4">{!! icon_svg('file-plus-2', 'size-4') !!}{{ __('wiki.first_page') }}</a>@endif
    </div>
@else
    <article>
        <nav class="flex flex-wrap items-center gap-1 text-sm text-muted" aria-label="{{ __('wiki.breadcrumb') }}">
            <a href="{{ route('wiki.space', $space) }}" class="hover:text-ink">{{ $space->label() }}</a>
            @foreach ($page->ancestors() as $a)<span>/</span><a href="{{ $a->url() }}" class="hover:text-ink">{{ $a->title }}</a>@endforeach
        </nav>
        <div class="mt-2 flex flex-wrap items-start justify-between gap-3">
            <div class="min-w-0">
                <h1 class="text-3xl sm:text-4xl">{{ $page->title }}</h1>
                <p class="mt-1 text-sm text-muted">{{ __('wiki.version_by', ['n' => $page->revision, 'name' => $page->author?->name ?? '—', 'date' => local_dt($page->updated_at)]) }}</p>
            </div>
            <div class="flex flex-wrap gap-2">
                @if ($canWrite)<a href="{{ route('wiki.edit', [$space, $page->slug]) }}" class="btn-primary btn-sm">{!! icon_svg('pencil', 'size-4') !!}{{ __('ui.edit') }}</a>@endif
                <a href="{{ route('wiki.history', [$space, $page->slug]) }}" class="btn btn-sm">{!! icon_svg('history', 'size-4') !!}{{ __('wiki.history') }}</a>
                <a href="{{ route('wiki.pdf', [$space, $page->slug]) }}" class="btn btn-sm" title="PDF">{!! icon_svg('file-down', 'size-4') !!}PDF</a>
                @if ($canWrite)
                    <div class="relative" x-data="{ open: false }" @click.outside="open = false" @keydown.escape="open = false">
                        <button type="button" class="btn btn-sm" @click="open = !open" :aria-expanded="open" aria-label="{{ __('wiki.more') }}">{!! icon_svg('ellipsis', 'size-4') !!}</button>
                        <div x-show="open" x-cloak class="absolute end-0 z-30 mt-2 w-72 space-y-1 rounded-2xl border border-line bg-surface p-2 shadow-xl">
                            <a href="{{ route('wiki.create', [$space, 'parent' => $page->id]) }}" class="flex items-center gap-2 rounded-xl px-3 py-2 font-semibold hover:bg-soft">{!! icon_svg('file-plus-2', 'size-4') !!}{{ __('wiki.new_child') }}</a>
                            <form method="POST" action="{{ route('wiki.move', [$space, $page->slug]) }}" class="rounded-xl px-3 py-2">
                                @csrf
                                <label class="label" for="move-parent">{{ __('wiki.move_under') }}</label>
                                <div class="flex gap-1.5">
                                    <select id="move-parent" name="parent_id" class="field min-h-9 text-sm">
                                        <option value="">{{ __('wiki.top_level') }}</option>
                                        @foreach ($space->pages()->whereKeyNot($page->id)->orderBy('title')->get(['id', 'title']) as $o)<option value="{{ $o->id }}" @selected($o->id === $page->parent_id)>{{ $o->title }}</option>@endforeach
                                    </select>
                                    <button class="btn btn-sm">{{ __('wiki.move') }}</button>
                                </div>
                            </form>
                            <form method="POST" action="{{ route('wiki.destroy', [$space, $page->slug]) }}" onsubmit="return confirm(@js(__('wiki.confirm_trash')))">
                                @csrf @method('DELETE')
                                <button class="flex w-full items-center gap-2 rounded-xl px-3 py-2 font-semibold text-bad hover:bg-soft">{!! icon_svg('trash-2', 'size-4') !!}{{ __('wiki.to_trash') }}</button>
                            </form>
                        </div>
                    </div>
                @endif
            </div>
        </div>
        @error('page')<p class="mt-3 rounded-xl bg-bad/10 p-3 text-sm font-semibold text-bad">{{ $message }}</p>@enderror

        <div class="card mt-5 sm:!p-8">
            @if (trim(strip_tags($html, '<img><hr><table>')) === '')
                <p class="text-muted">{{ __('wiki.empty_page') }}</p>
            @else
                <div class="wiki-prose">{!! $html !!}</div>
            @endif
        </div>

        @if ($children->isNotEmpty())
            <section class="mt-6">
                <h2 class="text-lg">{{ __('wiki.subpages') }}</h2>
                <div class="mt-2 grid gap-2 sm:grid-cols-2">
                    @foreach ($children as $c)<a href="{{ $c->url() }}" class="card-click flex items-center gap-2 !p-3 font-semibold">{!! icon_svg('file-text', 'size-4 text-muted') !!}{{ $c->title }}</a>@endforeach
                </div>
            </section>
        @endif

        <div class="mt-6 grid gap-6 lg:grid-cols-2">
            <section class="card">
                <h2 class="flex items-center gap-2 text-base">{!! icon_svg('link-2', 'size-4') !!}{{ __('wiki.backlinks') }}</h2>
                <ul class="mt-2 space-y-1 text-sm">
                    @forelse ($backlinks as $b)
                        <li><a href="{{ $b->url() }}" class="font-semibold hover:underline">{{ $b->title }}</a>@if ($b->space_id !== $space->id)<span class="text-muted"> · {{ $b->space->label() }}</span>@endif</li>
                    @empty
                        <li class="text-muted">{{ __('wiki.no_backlinks') }}</li>
                    @endforelse
                </ul>
                <p class="hint">{{ __('wiki.links_hint') }}</p>
            </section>
            <section class="card">
                <h2 class="flex items-center gap-2 text-base">{!! icon_svg('paperclip', 'size-4') !!}{{ __('wiki.files') }}</h2>
                <ul class="mt-2 divide-y divide-line text-sm">
                    @forelse ($page->files as $f)
                        <li class="flex items-center gap-2 py-1.5">
                            <a href="{{ $f->url() }}" class="min-w-0 flex-1 truncate font-semibold hover:underline">{{ $f->name }}</a>
                            <span class="text-muted tabular-nums">{{ number_format($f->size / 1024, 0, ',', '.') }} KB</span>
                            @if ($canWrite)
                                <form method="POST" action="{{ route('wiki.file.destroy', $f) }}" onsubmit="return confirm(@js(__('wiki.confirm_file')))">@csrf @method('DELETE')
                                    <button class="icon-btn size-7 hover:!text-bad" aria-label="{{ __('ui.delete') }}">{!! icon_svg('x', 'size-3.5') !!}</button></form>
                            @endif
                        </li>
                    @empty
                        <li class="py-1.5 text-muted">{{ __('wiki.no_files') }}</li>
                    @endforelse
                </ul>
                @if ($canWrite)
                    <form method="POST" action="{{ route('wiki.upload', $space) }}" enctype="multipart/form-data" class="mt-3 flex gap-2">
                        @csrf <input type="hidden" name="page_id" value="{{ $page->id }}">
                        <input type="file" name="file" required class="field min-h-10 py-1.5 text-sm" aria-label="{{ __('wiki.upload') }}">
                        <button class="btn btn-sm shrink-0">{{ __('wiki.upload') }}</button>
                    </form>
                    @error('file')<p class="mt-1 text-sm font-semibold text-bad">{{ $message }}</p>@enderror
                @endif
            </section>
        </div>

        <section class="card mt-6" id="comments">
            <h2 class="flex items-center gap-2 text-base">{!! icon_svg('message-square', 'size-4') !!}{{ __('ui.comments.title') }}</h2>
            @include('partials.comments', ['comments' => $page->comments, 'action' => auth()->user()->hasRole('auditor') ? null : route('wiki.comments.store', [$space, $page->slug])])
        </section>
    </article>
@endif
@endsection
