{{-- The running timer, in the header on every page. Expects $timer (TimeEntry or null). --}}
@if ($timer)
    <div x-data="timer(@js(['started' => $timer->started_at->toIso8601String()]))" class="flex items-center gap-1 rounded-xl bg-brand ps-3 text-on-brand">
        <a href="{{ $timer->task ? route('tasks.show', $timer->task) : route('time.index') }}" class="flex min-h-9 items-center gap-2 text-sm font-bold" title="{{ __('ui.time.running', ['task' => $timer->task_code]) }}">
            <span class="relative flex size-2"><span class="absolute inline-flex size-full animate-ping rounded-full bg-current opacity-60"></span><span class="relative inline-flex size-2 rounded-full bg-current"></span></span>
            <span class="hidden sm:inline">{{ $timer->task_code }}</span>
            <span class="tabular-nums" x-text="elapsed">0:00:00</span>
        </a>
        <form method="POST" action="{{ route('time.stop') }}">
            @csrf
            <button class="inline-flex size-9 items-center justify-center rounded-xl hover:bg-black/10" aria-label="{{ __('ui.time.stop') }}" title="{{ __('ui.time.stop') }}">{!! icon_svg('square', 'size-4 fill-current') !!}</button>
        </form>
    </div>
@endif
