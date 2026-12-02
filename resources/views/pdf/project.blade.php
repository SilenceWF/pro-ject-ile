@php($c = \App\Packs\PackLoader::normaliseColors((array) setting('branding.colors', []))['light'])
@php($head = $c['header'] ?? '#3A1838')
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<head>
<meta charset="utf-8">
<style>
    @page { margin: 14mm 12mm 16mm; }
    body { font-family: 'DejaVu Sans', sans-serif; font-size: 8.5pt; color: #1d1520; }
    .head { width: 100%; border-bottom: 0.8mm solid {{ $head }}; padding-bottom: 3mm; margin-bottom: 4mm; }
    .head td { vertical-align: top; }
    h1 { font-size: 15pt; margin: 0 0 1mm; }
    h2 { font-size: 10.5pt; margin: 6mm 0 2mm; color: {{ $head }}; }
    .muted { color: #6d6370; }
    .meta { width: 100%; border-collapse: collapse; }
    .meta td { border: 0.2mm solid #d9d2d6; padding: 1.8mm 2.5mm; width: 25%; vertical-align: top; }
    .k { display: block; font-size: 6.5pt; color: #6d6370; }
    table.list { width: 100%; border-collapse: collapse; }
    table.list th { background: {{ $head }}; color: #fff; font-size: 7pt; text-align: left; padding: 1.6mm 2mm; }
    table.list td { border-bottom: 0.2mm solid #e7e1e4; padding: 1.6mm 2mm; vertical-align: top; }
    tr { page-break-inside: avoid; }
    .late { color: #c0322b; font-weight: bold; }
    .sub { padding-left: 5mm; }
    .desc { white-space: pre-line; }
    .footer { position: fixed; bottom: -10mm; left: 0; right: 0; font-size: 6.5pt; color: #6d6370; }
</style>
</head>
<body>
<div class="footer">{{ setting('company.legal_name', setting('company.name')) }} · {{ $project->key }} · {{ __('ui.export.generated', ['date' => local_dt(now()), 'name' => auth()->user()->name]) }}</div>
<table class="head"><tr>
    <td>@if ($logo)<img src="{{ $logo }}" style="height: 10mm; float: left; margin-right: 4mm;">@endif
        <h1>{{ $project->title }}</h1><span class="muted">{{ $project->key }} · {{ __('ui.project.statuses.'.$project->status) }}</span></td>
    <td style="text-align: right;" class="muted">{{ __('ui.export.project_card') }}<br>{{ local_dt(now()) }}</td>
</tr></table>

<table class="meta"><tr>
    <td><span class="k">{{ upper(__('ui.project.fields.owner')) }}</span>{{ $project->owner?->name ?? '—' }}</td>
    <td><span class="k">{{ upper(__('ui.project.fields.start_date')) }} → {{ upper(__('ui.project.fields.due_date')) }}</span>{{ local_date($project->start_date) }} → {{ local_date($project->due_date) }}</td>
    <td><span class="k">{{ upper(__('ui.export.progress')) }}</span>{{ __('ui.project.progress', $progress) }}</td>
    <td><span class="k">{{ upper(__('ui.project.next_action')) }}</span>{{ $project->next_action ?: '—' }}@if ($project->next_action_due) ({{ local_date($project->next_action_due) }})@endif</td>
</tr></table>

@if ($project->description)
    <h2>{{ __('ui.project.fields.description') }}</h2>
    <div class="desc">{{ $project->description }}</div>
@endif

<h2>{{ __('ui.project.members') }}</h2>
<div>@foreach ($team as $m){{ $m['name'] }} ({{ __('ui.project.roles.'.$m['role']) }})@if (! $loop->last) · @endif @endforeach</div>

<h2>{{ __('ui.export.tasks') }} · {{ $tasks->count() }}</h2>
<table class="list">
    <thead><tr><th style="width: 16mm">#</th><th>{{ __('ui.task.fields.title') }}</th><th style="width: 24mm">{{ __('ui.task.fields.status_id') }}</th><th style="width: 34mm">{{ __('ui.task.fields.assignee_id') }}</th><th style="width: 17mm">{{ __('ui.task.fields.due_date') }}</th></tr></thead>
    <tbody>
    @foreach ($tasks as $t)
        <tr>
            <td>{{ $project->key }}-{{ $t->number }}</td>
            <td class="{{ $t->parent_id ? 'sub' : '' }}">{{ $t->parent_id ? '↳ ' : '' }}{{ $t->title }}</td>
            <td>{{ $t->status->label() }}</td>
            <td>{{ $t->assignee?->name ?? $t->department?->label() ?? '' }}</td>
            <td class="{{ $t->isOverdue() ? 'late' : '' }}">{{ $t->due_date ? local_date($t->due_date) : '' }}</td>
        </tr>
    @endforeach
    </tbody>
</table>

<h2>{{ __('ui.activity.title') }}</h2>
<table class="list">
    <tbody>
    @foreach ($activities as $a)
        <tr><td style="width: 26mm" class="muted">{{ local_dt($a->created_at) }}</td><td><b>{{ $a->user?->name ?? __('ui.activity.system') }}</b> {{ $a->describe() }}</td></tr>
    @endforeach
    </tbody>
</table>
</body>
</html>
