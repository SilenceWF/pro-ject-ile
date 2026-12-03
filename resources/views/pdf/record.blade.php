@php($c = \App\Packs\PackLoader::normaliseColors((array) setting('branding.colors', []))['light'])
@php($head = $c['header'] ?? '#3A1838')
@php($stages = $project->stageLog->groupBy('stage_key'))
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<head>
<meta charset="utf-8">
<style>
    @page { margin: 14mm 12mm 18mm; }
    body { font-family: 'DejaVu Sans', sans-serif; font-size: 8.5pt; color: #1d1520; }
    .head { width: 100%; border-bottom: 0.8mm solid {{ $head }}; padding-bottom: 3mm; margin-bottom: 4mm; }
    .head td { vertical-align: top; }
    h1 { font-size: 14pt; margin: 0 0 1mm; }
    h2 { font-size: 10pt; margin: 5mm 0 2mm; color: {{ $head }}; }
    h3 { font-size: 8.5pt; margin: 3mm 0 1mm; color: #6d6370; }
    .muted { color: #6d6370; }
    .meta { width: 100%; border-collapse: collapse; }
    .meta td { border: 0.2mm solid #d9d2d6; padding: 1.8mm 2.5mm; width: 25%; vertical-align: top; }
    .k { display: block; font-size: 6.5pt; color: #6d6370; }
    table.list { width: 100%; border-collapse: collapse; }
    table.list th { background: {{ $head }}; color: #fff; font-size: 7pt; text-align: left; padding: 1.5mm 2mm; }
    table.list td { border-bottom: 0.2mm solid #e7e1e4; padding: 1.5mm 2mm; vertical-align: top; }
    table.kv td { border-bottom: 0.2mm solid #eee8eb; padding: 1.2mm 2mm; vertical-align: top; }
    table.kv td.l { width: 55mm; color: #6d6370; }
    tr { page-break-inside: avoid; }
    .pre { white-space: pre-line; }
    .now { font-weight: bold; }
    .sign { width: 100%; margin-top: 12mm; } .sign td { width: 50%; padding-right: 8mm; vertical-align: bottom; }
    .line { border-top: 0.2mm solid #1d1520; margin-top: 14mm; padding-top: 1.5mm; font-size: 8pt; }
    .footer { position: fixed; bottom: -12mm; left: 0; right: 0; font-size: 6.5pt; color: #6d6370; }
</style>
</head>
<body>
<div class="footer">{{ setting('company.legal_name', setting('company.name')) }} · {{ $project->key }} · {{ __('ui.export.generated', ['date' => local_dt(now()), 'name' => auth()->user()->name]) }}</div>
<table class="head"><tr>
    <td>@if ($logo)<img src="{{ $logo }}" style="height: 10mm; float: left; margin-right: 4mm;">@endif
        <h1>{{ $def->recordTitle() ?: __('ui.request.record_pdf') }}</h1><span class="muted">{{ $def->name() }}</span></td>
    <td style="text-align: right;"><strong style="font-size: 12pt;">{{ $project->key }}</strong><br><span class="muted">{{ __('ui.request.statuses.'.$project->request_status) }}</span></td>
</tr></table>

<table class="meta"><tr>
    <td><span class="k">{{ upper(__('ui.project.fields.title')) }}</span><strong>{{ $project->title }}</strong></td>
    <td><span class="k">{{ upper(__('ui.request.requester')) }}</span>{{ $project->requester?->name ?? '—' }}<br><span class="muted">{{ local_dt($project->created_at) }}</span></td>
    <td><span class="k">{{ upper(__('ui.request.stage')) }}</span>{{ $def->stageIndex($project->stage_key) + 1 }}. {{ loc($def->stage($project->stage_key)['name'] ?? null) }}</td>
    <td><span class="k">{{ upper(__('ui.request.decision')) }}</span>{{ $project->decision ? loc($def->decision($project->decision)['label'] ?? $project->decision) : '—' }}</td>
</tr></table>
@if ($project->decision_note)<p class="pre"><span class="muted">{{ __('ui.request.decision_note') }}:</span> {{ $project->decision_note }}</p>@endif

<h2>{{ __('ui.request.data_title') }}</h2>
@foreach ($sections as $section)
    <h3>{{ upper($section['name']) }}</h3>
    <table class="kv" style="width: 100%; border-collapse: collapse;">
        @foreach ($section['rows'] as $row)<tr><td class="l">{{ $row['label'] }}</td><td class="pre">{{ $row['value'] }}</td></tr>@endforeach
    </table>
@endforeach

<h2>{{ __('ui.request.team') }}</h2>
<div>{{ $team->map(fn ($d) => $d->label())->implode(' · ') ?: '—' }}</div>

<h2>{{ __('ui.request.stages') }}</h2>
<table class="list">
    <thead><tr><th style="width: 8mm">#</th><th>{{ __('ui.request.stage') }}</th><th style="width: 52mm">{{ __('ui.request.reference') }}</th><th style="width: 24mm">{{ __('ui.request.entered') }}</th><th style="width: 24mm">{{ __('ui.request.left') }}</th></tr></thead>
    <tbody>
    @foreach ($def->stages() as $i => $s)
        @php($log = $stages->get($s['key']))
        <tr class="{{ $s['key'] === $project->stage_key ? 'now' : '' }}">
            @php($skipped = $log && $log->every(fn ($r) => $r->skipped))
            @php($overrides = $log ? $log->where('outcome', 'override') : collect())
            <td>{{ $i + 1 }}</td>
            <td>{{ loc($s['name']) }}@if ($skipped) <span class="muted">· {{ __('ui.flow.not_required') }}</span>@endif
                @foreach ($overrides as $o)<br><span class="muted">{{ __('ui.flow.overridden', ['reason' => $o->note]) }}</span>@endforeach</td>
            <td class="muted">{{ loc($s['ref'] ?? null) }}</td>
            @if ($skipped)<td colspan="2" class="muted">—</td>
            @else<td>{{ $log ? local_dt($log->first()->entered_at, 'd/m/Y') : '' }}</td><td>{{ $log && $log->last()->left_at ? local_dt($log->last()->left_at, 'd/m/Y') : '' }}</td>@endif
        </tr>
    @endforeach
    </tbody>
</table>

@if ($tasks->isNotEmpty())
    <h2>{{ __('ui.export.tasks') }}</h2>
    <table class="list">
        <thead><tr><th style="width: 22mm">#</th><th>{{ __('ui.task.fields.title') }}</th><th style="width: 30mm">{{ __('ui.task.fields.department_id') }}</th><th style="width: 22mm">{{ __('ui.task.fields.status_id') }}</th><th style="width: 18mm">{{ __('ui.task.fields.due_date') }}</th></tr></thead>
        <tbody>@foreach ($tasks as $t)
            <tr><td>{{ $project->key }}-{{ $t->number }}</td><td>{{ $t->title }}@if ($t->assignee)<br><span class="muted">{{ $t->assignee->name }}</span>@endif</td><td>{{ $t->department?->label() }}</td><td>{{ $t->status->label() }}</td><td>{{ local_date($t->due_date) }}</td></tr>
        @endforeach</tbody>
    </table>
@endif

@if ($activities->isNotEmpty())
    <h2>{{ __('ui.activity.title') }}</h2>
    <table class="list"><tbody>
        @foreach ($activities as $a)<tr><td style="width: 26mm" class="muted">{{ local_dt($a->created_at) }}</td><td><b>{{ $a->user?->name ?? __('ui.activity.system') }}</b> {{ $a->describe() }}</td></tr>@endforeach
    </tbody></table>
@endif

@if ($def->signatures())
    <table class="sign"><tr>
        @foreach ($def->signatures() as $s)<td><div class="line">{{ loc($s) }}</div></td>@endforeach
    </tr></table>
@endif
</body>
</html>
