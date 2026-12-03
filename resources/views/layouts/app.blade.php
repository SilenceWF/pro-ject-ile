<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<head>
    @include('partials.head')
</head>
<body class="min-h-screen">
    @php
        $me = auth()->user();
        $unread = $me->unreadNotifications()->count();
        $tabs = [
            ['home', __('ui.nav.my_work'), 'home', 'home'],
            ['projects.index', __('ui.nav.projects'), 'projects.*|tasks.*', 'folder-kanban'],
            ['wiki.index', __('ui.nav.wiki'), 'wiki.*', 'book-open'],
        ];
        if (\App\Models\Process::active()->exists()) {
            array_splice($tabs, 1, 0, [['requests.index', __('ui.nav.requests'), 'requests.*', 'inbox']]);
        }
        if ($me->seesEverything()) {
            $tabs[] = ['admin.dashboard', __('ui.nav.admin'), 'admin.*', 'settings'];
        }
    @endphp
    <header class="bg-header text-white">
        <div class="mx-auto flex max-w-[1320px] flex-wrap items-center gap-x-4 gap-y-2 px-4 pt-3.5 sm:px-6">
            <a href="{{ route('home') }}" class="me-2 flex items-center">@include('partials.logo', ['size' => 'h-9'])</a>

            <div class="ms-auto flex items-center gap-2">
                @include('partials.timer', ['timer' => app(\App\Services\TimeTracking::class)->running($me)])
                <a href="{{ route('notifications.index') }}" class="relative inline-flex size-9 items-center justify-center rounded-xl bg-white/10 hover:bg-white/20" title="{{ __('ui.nav.notifications') }}" aria-label="{{ __('ui.nav.notifications') }}">
                    {!! icon_svg('bell', 'size-[18px]') !!}
                    @if ($unread)
                        <span class="absolute -end-1 -top-1 min-w-5 rounded-full bg-brand px-1.5 text-center text-[11px] leading-5 font-extrabold text-on-brand">{{ $unread > 99 ? '99+' : $unread }}</span>
                    @endif
                </a>
                @include('partials.theme-toggle')
                @include('partials.locale')
                <div class="relative" x-data="{ open: false }" @click.outside="open = false" @keydown.escape="open = false">
                    <button type="button" @click="open = !open" class="flex items-center gap-2 rounded-xl px-1.5 py-1 hover:bg-white/10" :aria-expanded="open">
                        <span class="avatar !bg-white/90 !text-[#3a1838]">{{ $me->initials() }}</span>
                        <span class="hidden max-w-40 truncate text-sm font-bold lg:inline">{{ $me->name }}</span>
                    </button>
                    <div x-show="open" x-cloak x-transition.opacity class="absolute end-0 z-30 mt-2 w-60 rounded-2xl border border-line bg-surface p-2 text-ink shadow-xl">
                        <div class="px-3 py-2">
                            <div class="truncate font-bold">{{ $me->name }}</div>
                            <div class="truncate text-sm text-muted">{{ $me->email }}</div>
                            <div class="mt-1 text-xs font-bold text-muted">{{ __('ui.roles.'.$me->role) }}</div>
                        </div>
                        @if (\App\Services\TimeTracking::enabled())
                            <a href="{{ route('time.index') }}" class="flex w-full items-center gap-2 rounded-xl px-3 py-2 font-semibold hover:bg-soft">{!! icon_svg('timer', 'size-4') !!}{{ __('ui.time.my_time') }}</a>
                        @endif
                        <form method="POST" action="{{ route('logout') }}">
                            @csrf
                            <button class="flex w-full items-center gap-2 rounded-xl px-3 py-2 text-start font-semibold hover:bg-soft">{!! icon_svg('log-out', 'size-4') !!}{{ __('ui.nav.logout') }}</button>
                        </form>
                    </div>
                </div>
            </div>
        </div>
        <nav class="mx-auto mt-3 flex max-w-[1320px] gap-1 overflow-x-auto px-4 sm:px-6" aria-label="{{ __('ui.nav.main') }}">
            @foreach ($tabs as [$route, $label, $pattern, $icon])
                @php($on = request()->routeIs(...explode('|', $pattern)))
                <a href="{{ route($route) }}" @class(['flex flex-none items-center gap-2 rounded-t-xl px-4 py-3 text-[15px] font-bold', 'bg-canvas text-ink' => $on, 'text-white/80 hover:text-white' => ! $on]) @if ($on) aria-current="page" @endif>
                    {!! icon_svg($icon, 'size-4') !!}{{ $label }}
                </a>
            @endforeach
        </nav>
    </header>

    <main class="mx-auto max-w-[1320px] px-4 py-6 sm:px-6 sm:py-8">
        @include('partials.flash')
        @yield('content')
    </main>

    <footer class="mx-auto max-w-[1320px] px-4 pb-10 text-sm text-muted sm:px-6">
        {{ setting('company.legal_name', setting('company.name')) }}@if (setting('company.frameworks')) · {{ loc(setting('company.frameworks')) }}@endif
    </footer>
    <div x-data="toast" x-show="open" x-cloak x-transition.opacity @toast.window="show($event.detail)" role="status" aria-live="polite"
        class="fixed bottom-6 left-1/2 z-50 -translate-x-1/2 rounded-xl bg-header px-4 py-3 text-[15px] text-white shadow-xl" x-text="text"></div>
    @stack('scripts')
</body>
</html>
