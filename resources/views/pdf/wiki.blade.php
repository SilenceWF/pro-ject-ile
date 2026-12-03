@php($c = \App\Packs\PackLoader::normaliseColors((array) setting('branding.colors', []))['light'])
@php($head = $c['header'] ?? '#3A1838')
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<head>
<meta charset="utf-8">
<style>
    @page { margin: 16mm 15mm 18mm; }
    body { font-family: 'DejaVu Sans', sans-serif; font-size: 10pt; line-height: 1.5; color: #1d1520; }
    .head { width: 100%; border-bottom: 0.8mm solid {{ $head }}; padding-bottom: 3mm; margin-bottom: 6mm; }
    .head td { vertical-align: top; }
    h1 { font-size: 18pt; margin: 0 0 1mm; }
    h2 { font-size: 13pt; margin: 6mm 0 2mm; color: {{ $head }}; }
    h3 { font-size: 11.5pt; margin: 5mm 0 1.5mm; }
    h4 { font-size: 10.5pt; margin: 4mm 0 1mm; }
    p { margin: 0 0 2.5mm; }
    .muted { color: #6d6370; }
    a { color: {{ $head }}; }
    ul, ol { margin: 0 0 2.5mm; padding-left: 6mm; }
    li p { margin: 0; }
    ul[data-type="taskList"] { list-style: none; padding-left: 1mm; }
    blockquote { border-left: 1mm solid {{ $c['primary'] ?? '#F08A24' }}; margin: 0 0 3mm; padding: 1mm 0 1mm 4mm; color: #4d444f; }
    code { background: #f1edef; padding: 0 1mm; font-size: 9pt; }
    pre { background: #f6f3f5; border: 0.2mm solid #d9d2d6; padding: 3mm; font-size: 8.5pt; white-space: pre-wrap; }
    table { width: 100%; border-collapse: collapse; margin: 0 0 3mm; }
    th, td { border: 0.2mm solid #d9d2d6; padding: 1.5mm 2mm; vertical-align: top; text-align: left; }
    th { background: #f1edef; }
    img { max-width: 100%; }
    hr { border: 0; border-top: 0.2mm solid #d9d2d6; margin: 5mm 0; }
    .footer { position: fixed; bottom: -11mm; left: 0; right: 0; font-size: 7pt; color: #6d6370; }
</style>
</head>
<body>
<div class="footer">{{ setting('company.legal_name', setting('company.name')) }} · {{ $space->label() }} · v{{ $page->revision }} · {{ __('ui.export.generated', ['date' => local_dt(now()), 'name' => auth()->user()->name]) }}</div>
<table class="head"><tr>
    <td>@if ($logo)<img src="{{ $logo }}" style="height: 10mm; float: left; margin-right: 4mm;">@endif
        <h1>{{ $page->title }}</h1><span class="muted">{{ $space->label() }}</span></td>
    <td style="text-align: right;" class="muted">{{ __('wiki.version') }} {{ $page->revision }}<br>{{ $page->author?->name }}<br>{{ local_dt($page->updated_at) }}</td>
</tr></table>
{!! $html !!}
</body>
</html>
