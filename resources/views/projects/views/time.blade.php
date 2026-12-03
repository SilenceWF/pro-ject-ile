{{-- Project → Time: hours per task and department; per person only for leads and admins. --}}
@use('App\Support\Duration')
<div class="space-y-5">
    <form method="GET" action="{{ route('projects.show', $project) }}" class="flex flex-wrap items-end gap-2">
        <input type="hidden" name="view" value="time">
        <div><label class="label" for="t-from">{{ __('ui.time.from') }}</label><input class="field min-h-10 px-2.5" type="date" id="t-from" name="from" value="{{ request('from') }}"></div>
        <div><label class="label" for="t-to">{{ __('ui.time.to') }}</label><input class="field min-h-10 px-2.5" type="date" id="t-to" name="to" value="{{ request('to') }}"></div>
        <button class="btn btn-sm">{{ __('ui.time.apply') }}</button>
        @if (request('from') || request('to'))<a href="{{ route('projects.show', [$project, 'view' => 'time']) }}" class="btn-ghost btn-sm">{{ __('ui.time.all_time') }}</a>@endif
        <a href="{{ route('projects.export.time', [$project] + array_filter(['from' => request('from'), 'to' => request('to')])) }}" class="btn btn-sm ms-auto">{!! icon_svg('file-spreadsheet', 'size-4') !!}{{ __('ui.export.excel') }}</a>
    </form>

    <div class="grid gap-3 sm:grid-cols-3">
        <div class="kpi"><b>{{ Duration::format($time['total']) }}</b><span>{{ __('ui.time.logged') }}</span></div>
        <div class="kpi"><b>{{ Duration::format($time['estimate']) }}</b><span>{{ __('ui.time.estimated') }}</span></div>
        <div class="kpi"><b @class(['text-bad' => $time['estimate'] && $time['total'] > $time['estimate']])>{{ $time['estimate'] ? round($time['total'] / $time['estimate'] * 100).'%' : '—' }}</b><span>{{ __('ui.time.of_estimate') }}</span></div>
    </div>

    @if ($time['tasks']->isEmpty())
        <div class="rounded-2xl border border-dashed border-line p-6 text-muted">{{ __('ui.time.none') }}</div>
    @else
        <div class="grid items-start gap-5 lg:grid-cols-[minmax(0,2fr)_minmax(0,1fr)]">
            <section class="card !p-0">
                <h2 class="px-5 pt-5 text-lg">{{ __('ui.time.by_task') }}</h2>
                <table class="table-clean table-stack mt-2">
                    <thead><tr><th>{{ __('ui.task.fields.title') }}</th><th class="text-end">{{ __('ui.time.hours') }}</th><th class="text-end">{{ __('ui.time.estimate') }}</th><th class="text-end">{{ __('ui.time.difference') }}</th></tr></thead>
                    <tbody>
                        @foreach ($time['tasks'] as $r)
                            <tr>
                                <td data-l="{{ __('ui.task.fields.title') }}">
                                    @if ($r['task'])<a href="{{ route('tasks.show', $r['task']) }}" class="font-semibold hover:underline">{{ $r['title'] }}</a>@else<span class="text-muted">{{ __('ui.time.deleted_task') }}</span>@endif
                                    <div class="text-[13px] text-muted tabular-nums">{{ $r['code'] }}</div>
                                </td>
                                <td data-l="{{ __('ui.time.hours') }}" class="text-end font-bold tabular-nums">{{ Duration::format($r['minutes']) }}</td>
                                <td data-l="{{ __('ui.time.estimate') }}" class="text-end tabular-nums text-muted">{{ $r['estimate'] !== null ? Duration::format($r['estimate']) : '—' }}</td>
                                <td data-l="{{ __('ui.time.difference') }}" @class(['text-end tabular-nums', 'font-bold text-bad' => $r['over'], 'text-ok' => $r['estimate'] !== null && ! $r['over']])>
                                    @if ($r['estimate'] !== null){{ $r['over'] ? '+' : '−' }}{{ Duration::format(abs($r['minutes'] - $r['estimate'])) }}@endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </section>

            <div class="space-y-5">
                <section class="card">
                    <h2 class="text-lg">{{ __('ui.time.by_department') }}</h2>
                    <ul class="mt-3 space-y-2">
                        @foreach ($time['departments'] as $r)
                            <li>
                                <div class="flex justify-between gap-2 text-sm"><span class="font-semibold">{{ $r['department']?->label() ?? __('ui.time.no_department') }}</span><span class="font-bold tabular-nums">{{ Duration::format($r['minutes']) }}</span></div>
                                <div class="mt-1 h-1.5 overflow-hidden rounded-full bg-soft"><div class="h-full rounded-full" style="width: {{ $time['total'] ? round($r['minutes'] / $time['total'] * 100) : 0 }}%; background: {{ $r['department']?->color ?? 'var(--color-muted)' }}"></div></div>
                            </li>
                        @endforeach
                    </ul>
                </section>

                @if ($seesPeople)
                    <section class="card">
                        <h2 class="text-lg">{{ __('ui.time.by_person') }}</h2>
                        <p class="hint">{{ __('ui.time.people_hint') }}</p>
                        <ul class="mt-3 divide-y divide-line text-sm">
                            @foreach ($time['people'] as $r)
                                <li class="flex items-center justify-between gap-2 py-2"><span class="flex items-center gap-2"><span class="avatar">{{ $r['user']->initials() }}</span>{{ $r['user']->name }}</span><span class="font-bold tabular-nums">{{ Duration::format($r['minutes']) }}</span></li>
                            @endforeach
                        </ul>
                    </section>
                @else
                    <p class="rounded-xl bg-soft p-3 text-sm text-muted">{!! icon_svg('shield', 'inline size-4 align-[-3px]') !!} {{ __('ui.time.totals_only') }}</p>
                @endif
            </div>
        </div>
    @endif
</div>
