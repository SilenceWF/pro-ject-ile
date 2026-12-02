@extends('layouts.app', ['title' => __('ui.nav.notifications')])

@section('content')
<div class="flex flex-wrap items-end justify-between gap-4">
    <h1 class="text-3xl sm:text-4xl">{{ __('ui.nav.notifications') }}</h1>
    @if (auth()->user()->unreadNotifications()->exists())
        <form method="POST" action="{{ route('notifications.read') }}">@csrf<button class="btn btn-sm">{!! icon_svg('check-check', 'size-4') !!}{{ __('ui.notifications.mark_all') }}</button></form>
    @endif
</div>
<div class="card mt-6 !p-0">
    <ul class="divide-y divide-line">
        @forelse ($notifications as $n)
            <li>
                <a href="{{ route('notifications.open', $n->id) }}" @class(['flex gap-3 px-4 py-3 hover:bg-soft', 'bg-brand-soft' => ! $n->read_at])>
                    <span @class(['mt-2 size-2 shrink-0 rounded-full', 'bg-brand' => ! $n->read_at, 'bg-transparent' => $n->read_at])></span>
                    <span class="min-w-0 flex-1">
                        <span class="block">{{ __('ui.notifications.'.($n->data['kind'] ?? 'generic'), (array) ($n->data['params'] ?? [])) }}</span>
                        @if (! empty($n->data['details']))<span class="mt-0.5 block truncate text-sm text-muted">{{ $n->data['details'] }}</span>@endif
                        <span class="text-[13px] text-muted">{{ local_dt($n->created_at) }}</span>
                    </span>
                </a>
            </li>
        @empty
            <li class="p-6 text-muted">{{ __('ui.notifications.none') }}</li>
        @endforelse
    </ul>
</div>
<div class="mt-4">{{ $notifications->links() }}</div>
@endsection
