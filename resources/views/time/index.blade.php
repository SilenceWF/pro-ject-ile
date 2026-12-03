@extends('layouts.app', ['title' => __('ui.time.my_time')])

@section('content')
@use('App\Support\Duration')
<div x-data="timesheet(@js(['rows' => $rows, 'candidates' => $candidates, 'days' => $days, 'url' => route('time.cell'), 'messages' => ['error' => __('ui.time.not_saved')]]))">
    <div class="flex flex-wrap items-end justify-between gap-3">
        <div>
            <h1 class="text-3xl sm:text-4xl">{{ __('ui.time.my_time') }}</h1>
            <p class="mt-2 max-w-2xl text-muted">{{ __('ui.time.sheet_lead') }}</p>
        </div>
        <a href="{{ route('time.export', ['week' => $monday->toDateString()]) }}" class="btn btn-sm">{!! icon_svg('file-spreadsheet', 'size-4') !!}{{ __('ui.export.excel') }}</a>
    </div>

    @unless ($enabled)
        <p class="mt-4 rounded-xl bg-soft p-3 text-sm">{{ __('ui.time.disabled') }}</p>
    @endunless

    <div class="mt-6 flex flex-wrap items-center gap-2">
        <a href="{{ route('time.index', ['week' => $monday->copy()->subWeek()->toDateString()]) }}" class="icon-btn border border-line" aria-label="{{ __('ui.time.prev_week') }}">{!! icon_svg('chevron-left', 'size-4') !!}</a>
        <a href="{{ route('time.index', ['week' => $monday->copy()->addWeek()->toDateString()]) }}" class="icon-btn border border-line" aria-label="{{ __('ui.time.next_week') }}">{!! icon_svg('chevron-right', 'size-4') !!}</a>
        <h2 class="text-lg">{{ local_date($monday, 'd M') }} – {{ local_date($monday->copy()->addDays(6), 'd M Y') }}</h2>
        @unless ($monday->isSameDay(today_local()->startOfWeek(\Illuminate\Support\Carbon::MONDAY)))
            <a href="{{ route('time.index') }}" class="btn-ghost btn-sm">{{ __('ui.time.this_week') }}</a>
        @endunless
        <span class="ms-auto text-sm text-muted">{{ __('ui.time.week_total') }} <b class="text-lg text-ink tabular-nums" x-text="fmt(weekTotal) || '0:00'"></b></span>
    </div>

    <div class="card mt-3 overflow-x-auto !p-0">
        <table class="w-full min-w-[760px] border-collapse text-[15px]">
            <thead>
                <tr class="border-b border-line text-left text-sm text-muted">
                    <th class="px-4 py-3 font-bold">{{ __('ui.time.task') }}</th>
                    <template x-for="d in days" :key="d.date">
                        <th class="w-20 px-1 py-3 text-center font-bold" :class="d.today && 'text-brand'">
                            <span x-text="d.label"></span>
                            <span x-show="d.locked" class="ms-0.5 inline-block align-[-2px]" title="{{ __('ui.time.locked_day') }}">{!! icon_svg('lock', 'size-3') !!}</span>
                        </th>
                    </template>
                    <th class="w-20 px-3 py-3 text-end font-bold">{{ __('ui.time.total') }}</th>
                </tr>
            </thead>
            <tbody>
                <template x-for="row in rows" :key="row.task_id ?? row.code">
                    <tr class="border-b border-line">
                        <td class="max-w-72 px-4 py-2">
                            <template x-if="row.url"><a :href="row.url" class="block truncate font-semibold hover:underline" x-text="row.title"></a></template>
                            <template x-if="!row.url"><span class="block truncate text-muted" x-text="row.title"></span></template>
                            <span class="block truncate text-[13px] text-muted"><span class="tabular-nums" x-text="row.code"></span> · <span x-text="row.project"></span></span>
                        </td>
                        <template x-for="d in days" :key="d.date">
                            <td class="px-1 py-1.5" :class="d.today && 'bg-brand/5'">
                                <input class="field min-h-10 w-full px-1 text-center tabular-nums" inputmode="decimal" autocomplete="off" placeholder="·"
                                    :value="value(row, d.date)" :disabled="!row.editable || d.locked || d.future || {{ $enabled ? 'false' : 'true' }}"
                                    :class="(saving[row.task_id + ':' + d.date]) && 'opacity-50'"
                                    @change="save(row, d.date, $event.target)" @keydown.enter.prevent="$event.target.blur()"
                                    :aria-label="row.code + ' ' + d.label">
                            </td>
                        </template>
                        <td class="px-3 py-2 text-end font-bold tabular-nums" x-text="fmt(rowTotal(row))"></td>
                    </tr>
                </template>
                <tr x-show="!rows.length"><td colspan="9" class="px-4 py-6 text-center text-muted">{{ __('ui.time.sheet_empty') }}</td></tr>
            </tbody>
            <tfoot>
                <tr class="bg-soft text-sm">
                    <td class="px-4 py-2.5 font-bold">{{ __('ui.time.total') }}</td>
                    <template x-for="d in days" :key="d.date"><td class="px-1 py-2.5 text-center font-bold tabular-nums" x-text="fmt(dayTotal(d.date))"></td></template>
                    <td class="px-3 py-2.5 text-end text-base font-extrabold tabular-nums" x-text="fmt(weekTotal) || '0:00'"></td>
                </tr>
            </tfoot>
        </table>
    </div>

    @if ($enabled)
        <div class="mt-3 flex flex-wrap items-center gap-2">
            <select x-model="pick" class="field min-h-10 max-w-xl flex-1 text-sm" aria-label="{{ __('ui.time.add_row') }}">
                <option value="">{{ __('ui.time.add_row') }}…</option>
                <template x-for="c in available" :key="c.task_id"><option :value="c.task_id" x-text="c.code + ' · ' + c.title + ' (' + c.project + ')'"></option></template>
            </select>
            <button type="button" class="btn btn-sm" @click="addRow()" :disabled="!pick">{!! icon_svg('plus', 'size-4') !!}{{ __('ui.add') }}</button>
        </div>
    @endif
    <p class="hint mt-3">{{ __('ui.time.sheet_hint', ['days' => setting('time.lock_days', 14)]) }}</p>
</div>
@endsection
