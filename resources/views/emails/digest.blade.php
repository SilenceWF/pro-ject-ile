@php($brand = \App\Packs\PackLoader::normaliseColors((array) setting('branding.colors', []))['light'])
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<body style="margin:0;background:#f6f2ef;font-family:Segoe UI,Arial,sans-serif;color:#1d1520">
<div style="max-width:640px;margin:0 auto;padding:24px">
    <div style="background:{{ $brand['header'] ?? '#3a1838' }};color:#fff;border-radius:14px 14px 0 0;padding:18px 22px;font-size:18px;font-weight:800">{{ setting('company.name') }}</div>
    <div style="background:#fff;border-radius:0 0 14px 14px;padding:22px">
        <p style="margin:0 0 16px;color:#6d6370">{{ __('ui.digest.intro') }}</p>
        @if ($digest['new_requests']->isNotEmpty())
            <h2 style="font-size:16px;margin:18px 0 8px">{{ __('ui.digest.new_requests') }} · {{ $digest['new_requests']->count() }}</h2>
            <ul style="margin:0;padding-left:18px;font-size:14px">
                @foreach ($digest['new_requests'] as $p)<li style="margin:4px 0"><a href="{{ route('projects.show', [$p, 'view' => 'request']) }}" style="color:#1d1520">{{ $p->key }} · {{ $p->title }}</a></li>@endforeach
            </ul>
        @endif
        @foreach (['overdue', 'blocked'] as $group)
            @continue($digest[$group]->isEmpty())
            <h2 style="font-size:16px;margin:18px 0 8px">{{ __('ui.digest.'.$group) }} · {{ $digest[$group]->count() }}</h2>
            <table style="width:100%;border-collapse:collapse;font-size:14px">
                @foreach ($digest[$group] as $t)
                    <tr>
                        <td style="padding:7px 0;border-bottom:1px solid #e7e1e4"><a href="{{ route('tasks.show', $t) }}" style="color:#1d1520;font-weight:700;text-decoration:none">{{ $t->code() }} {{ $t->title }}</a><br><span style="color:#6d6370">{{ $t->project->title }} · {{ $t->assignee?->name ?? $t->department?->label() ?? '—' }}</span></td>
                        <td style="padding:7px 0;border-bottom:1px solid #e7e1e4;text-align:right;white-space:nowrap;color:{{ $t->isOverdue() ? '#c0322b' : '#6d6370' }};font-weight:700">{{ $t->due_date ? local_date($t->due_date) : '' }}</td>
                    </tr>
                @endforeach
            </table>
        @endforeach
        @if ($digest['no_next']->isNotEmpty())
            <h2 style="font-size:16px;margin:18px 0 8px">{{ __('ui.digest.no_next') }} · {{ $digest['no_next']->count() }}</h2>
            <ul style="margin:0;padding-left:18px;font-size:14px">
                @foreach ($digest['no_next'] as $p)<li style="margin:4px 0"><a href="{{ route('projects.show', $p) }}" style="color:#1d1520">{{ $p->key }} · {{ $p->title }}</a></li>@endforeach
            </ul>
        @endif
        <p style="margin:22px 0 0"><a href="{{ url('/') }}" style="display:inline-block;background:{{ $brand['primary'] ?? '#f08a24' }};color:{{ $brand['on_primary'] ?? '#2a1300' }};font-weight:800;text-decoration:none;padding:10px 16px;border-radius:10px">{{ __('ui.digest.open_app') }}</a></p>
    </div>
</div>
</body>
</html>
