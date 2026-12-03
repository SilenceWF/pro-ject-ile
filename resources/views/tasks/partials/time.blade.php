{{-- Task page → Time: timer, total against the estimate, entries. Expects $task and $time. --}}
@use('App\Support\Duration')
@php
    $pct = $time['estimate'] ? min(100, (int) round($time['total'] / max(1, $time['estimate']) * 100)) : null;
    $over = $time['estimate'] !== null && $time['total'] > $time['estimate'];
@endphp
<section class="card" id="time">
    <div class="flex items-center justify-between gap-2">
        <h2 class="flex items-center gap-2 text-base">{!! icon_svg('timer', 'size-4') !!}{{ __('ui.time.title') }}</h2>
        <span class="text-xl font-extrabold tabular-nums">{{ Duration::format($time['total']) }}@if ($time['estimate'] !== null)<span class="text-sm font-semibold text-muted"> / {{ Duration::format($time['estimate']) }}</span>@endif</span>
    </div>
    @if ($pct !== null)
        <div class="mt-2 h-2 overflow-hidden rounded-full bg-soft" role="progressbar" aria-valuenow="{{ $pct }}" aria-valuemin="0" aria-valuemax="100" aria-label="{{ __('ui.time.vs_estimate') }}">
            <div @class(['h-full rounded-full', 'bg-bad' => $over, 'bg-brand' => ! $over]) style="width: {{ $pct }}%"></div>
        </div>
        @if ($over)<p class="mt-1 text-sm font-semibold text-bad">{{ __('ui.time.over_by', ['time' => Duration::format($time['total'] - $time['estimate'])]) }}</p>@endif
    @endif

    @if ($time['canLog'])
        <div class="mt-4 flex gap-2">
            @if ($time['running'])
                <form method="POST" action="{{ route('time.stop') }}" class="flex-1" x-data="timer(@js(['started' => $time['running']->started_at->toIso8601String()]))">
                    @csrf
                    <button class="btn-dark w-full">{!! icon_svg('square', 'size-4 fill-current') !!}{{ __('ui.time.stop') }} · <span class="tabular-nums" x-text="elapsed"></span></button>
                </form>
            @else
                <form method="POST" action="{{ route('time.start', $task) }}" class="flex-1">
                    @csrf
                    <button class="btn-primary w-full">{!! icon_svg('play', 'size-4 fill-current') !!}{{ __('ui.time.start') }}</button>
                </form>
            @endif
        </div>

        <details class="mt-3 group" @if ($errors->hasAny(['duration', 'date'])) open @endif>
            <summary class="flex cursor-pointer list-none items-center gap-1.5 text-sm font-bold text-muted hover:text-ink">{!! icon_svg('plus', 'size-4') !!}{{ __('ui.time.add') }}</summary>
            <form method="POST" action="{{ route('time.store', $task) }}" class="mt-2 space-y-2">
                @csrf
                <div class="grid grid-cols-2 gap-2">
                    <div>
                        <label class="label" for="time-date">{{ __('ui.time.date') }}</label>
                        <input class="field px-2.5" type="date" id="time-date" name="date" value="{{ old('date', today_local()->toDateString()) }}" max="{{ today_local()->toDateString() }}" required>
                    </div>
                    <div>
                        <label class="label" for="time-duration">{{ __('ui.time.duration') }}</label>
                        <input class="field" id="time-duration" name="duration" value="{{ old('duration') }}" placeholder="1:30" required inputmode="decimal" autocomplete="off">
                    </div>
                </div>
                @error('duration')<p class="text-sm font-semibold text-bad">{{ $message }}</p>@enderror
                @error('date')<p class="text-sm font-semibold text-bad">{{ $message }}</p>@enderror
                <input class="field text-sm" name="note" value="{{ old('note') }}" maxlength="255" placeholder="{{ __('ui.time.note') }}" aria-label="{{ __('ui.time.note') }}">
                <p class="hint">{{ __('ui.time.duration_hint') }}</p>
                <button class="btn btn-sm w-full">{{ __('ui.add') }}</button>
            </form>
        </details>
    @endif

    @if ($time['entries']->isNotEmpty())
        <p class="mt-4 eyebrow">{{ $time['seesPeople'] ? __('ui.time.entries') : __('ui.time.my_entries') }}</p>
        <ul class="mt-1 divide-y divide-line text-sm">
            @foreach ($time['entries'] as $e)
                @php($mine = $time['service']->canChange($e, auth()->user()))
                <li class="py-2" x-data="{ edit: false }">
                    <div class="flex items-center gap-2">
                        <span class="w-12 shrink-0 font-bold tabular-nums">{{ Duration::format($e->minutes) }}</span>
                        <span class="min-w-0 flex-1">
                            <span class="block truncate">@if ($time['seesPeople']){{ $e->user->name }} · @endif<span class="text-muted">{{ local_date($e->work_date, 'D d/m') }}</span>
                                @if ($e->isLocked()){!! icon_svg('lock', 'inline size-3 text-muted align-[-1px]') !!}@endif</span>
                            @if ($e->note)<span class="block truncate text-muted">{{ $e->note }}</span>@endif
                        </span>
                        @if ($mine)
                            <button type="button" class="icon-btn size-8" @click="edit = !edit" aria-label="{{ __('ui.edit') }}">{!! icon_svg('pencil', 'size-3.5') !!}</button>
                            <form method="POST" action="{{ route('time.destroy', $e) }}" onsubmit="return confirm(@js(__('ui.time.confirm_delete')))">@csrf @method('DELETE')
                                <button class="icon-btn size-8 hover:!text-bad" aria-label="{{ __('ui.delete') }}">{!! icon_svg('trash-2', 'size-3.5') !!}</button></form>
                        @endif
                    </div>
                    @if ($mine)
                        <form x-show="edit" x-cloak method="POST" action="{{ route('time.update', $e) }}" class="mt-2 grid grid-cols-2 gap-2">
                            @csrf @method('PATCH')
                            <input class="field min-h-10 px-2.5 text-sm" type="date" name="date" value="{{ $e->work_date->toDateString() }}" max="{{ today_local()->toDateString() }}" aria-label="{{ __('ui.time.date') }}">
                            <input class="field min-h-10 text-sm" name="duration" value="{{ Duration::format($e->minutes) }}" aria-label="{{ __('ui.time.duration') }}">
                            <input class="field col-span-2 min-h-10 text-sm" name="note" value="{{ $e->note }}" maxlength="255" placeholder="{{ __('ui.time.note') }}" aria-label="{{ __('ui.time.note') }}">
                            <button class="btn-dark btn-sm col-span-2">{{ __('ui.save') }}</button>
                        </form>
                    @endif
                </li>
            @endforeach
        </ul>
    @elseif (! $time['seesPeople'] && $time['total'] > 0)
        <p class="mt-3 hint">{{ __('ui.time.totals_only') }}</p>
    @endif
</section>
