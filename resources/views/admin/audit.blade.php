@extends('layouts.app', ['title' => __('admin.nav.audit')])

@section('content')
@include('admin._nav')
<div class="flex flex-wrap items-end justify-between gap-4">
    <div><h1 class="text-3xl sm:text-4xl">{{ __('admin.audit.title') }}</h1><p class="mt-2 max-w-3xl text-muted">{{ __('admin.audit.lead') }}</p></div>
    <form method="GET"><select name="action" class="field !w-auto" onchange="this.form.submit()" aria-label="{{ __('admin.audit.action') }}"><option value="">{{ __('admin.audit.all_actions') }}</option>
        @foreach ($actions as $a)<option @selected(request('action') === $a)>{{ $a }}</option>@endforeach</select></form>
</div>
<p @class(['mt-4 flex items-center gap-2 rounded-xl px-4 py-3 font-semibold', 'bg-ok/10 text-ok' => ! $brokenLink, 'bg-bad/10 text-bad' => $brokenLink])>
    {!! icon_svg($brokenLink ? 'shield-alert' : 'shield-check', 'size-5') !!}{{ $brokenLink ? __('admin.settings.integrity_broken', ['id' => $brokenLink]) : __('admin.settings.integrity_ok') }}
</p>
<div class="card mt-4 overflow-x-auto !p-0"><table class="table-clean">
    <thead><tr><th>#</th><th>{{ __('admin.audit.when') }}</th><th>{{ __('admin.audit.action') }}</th><th>{{ __('admin.audit.actor') }}</th><th>{{ __('admin.audit.target') }}</th><th>IP</th><th>{{ __('admin.audit.details') }}</th></tr></thead>
    <tbody>@foreach ($logs as $log)
        <tr><td class="text-muted tabular-nums">{{ $log->id }}</td><td class="whitespace-nowrap tabular-nums">{{ local_dt($log->created_at, 'd/m/Y H:i:s') }}</td><td><code class="rounded bg-soft px-1.5 py-0.5 text-xs font-bold">{{ $log->action }}</code></td>
            <td>{{ $log->actor?->name }}</td><td>{{ $log->target?->name ?? ($log->subject_type ? $log->subject_type.' #'.$log->subject_id : '') }}</td><td class="text-muted">{{ $log->ip_address }}</td>
            <td class="max-w-xs truncate text-xs text-muted" title="{{ json_encode($log->metadata, JSON_UNESCAPED_UNICODE) }}">{{ $log->metadata ? json_encode($log->metadata, JSON_UNESCAPED_UNICODE) : '' }}</td></tr>
    @endforeach</tbody></table></div>
<div class="mt-5">{{ $logs->links() }}</div>
@endsection
