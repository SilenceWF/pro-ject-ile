@extends('wiki.layout', ['title' => __('wiki.trash')])

@section('wiki')
<h1 class="text-3xl">{{ __('wiki.trash') }}</h1>
<p class="mt-2 text-muted">{{ __('wiki.trash_lead') }}</p>
<ul class="card mt-5 divide-y divide-line !py-1">
    @forelse ($trashed as $p)
        <li class="flex flex-wrap items-center gap-3 py-3">
            <span class="min-w-0 flex-1"><b>{{ $p->title }}</b><span class="block text-[13px] text-muted">{{ __('wiki.trashed_at', ['date' => local_dt($p->deleted_at)]) }} · v{{ $p->revision }}</span></span>
            <form method="POST" action="{{ route('wiki.untrash', [$space, $p->id]) }}">@csrf<button class="btn btn-sm">{!! icon_svg('undo-2', 'size-4') !!}{{ __('wiki.untrash') }}</button></form>
            @if (auth()->user()->isAdmin())
                <form method="POST" action="{{ route('wiki.purge', [$space, $p->id]) }}" onsubmit="return confirm(@js(__('wiki.confirm_purge')))">@csrf @method('DELETE')<button class="btn-danger btn-sm">{{ __('wiki.purge') }}</button></form>
            @endif
        </li>
    @empty
        <li class="py-4 text-muted">{{ __('wiki.trash_empty') }}</li>
    @endforelse
</ul>
@endsection
