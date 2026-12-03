{{-- The morning summary for coordinators and project leads. --}}
@extends('emails.layout', ['reason' => __('ui.mail.reason.digest'), 'preheader' => __('ui.digest.subject', ['count' => $digest['count']])])

@php
    $h2 = 'margin:24px 0 8px;font-size:15px;font-weight:800;color:#1d1520';
    $row = 'padding:9px 0;border-bottom:1px solid #f1ecef;font-size:14px;vertical-align:top';
@endphp

@section('content')
    <div style="font-size:12px;font-weight:800;letter-spacing:.8px;color:{{ $brand['primary'] }};text-transform:uppercase">{{ __('ui.mail.digest') }} · {{ long_date(today_local()) }}</div>
    <h1 style="margin:8px 0 6px;font-size:22px;line-height:1.3;color:#1d1520;font-weight:800">{{ __('ui.mail.digest_title', ['name' => $user->name]) }}</h1>
    <p style="margin:0;font-size:15px;line-height:1.55;color:#4a4050">{{ __('ui.digest.intro') }}</p>

    @if ($digest['new_requests']->isNotEmpty())
        <h2 style="{{ $h2 }}">{{ __('ui.digest.new_requests') }} · {{ $digest['new_requests']->count() }}</h2>
        <table role="presentation" width="100%" cellpadding="0" cellspacing="0">
            @foreach ($digest['new_requests'] as $p)
                <tr><td style="{{ $row }}"><a href="{{ route('projects.show', [$p, 'view' => 'request']) }}" style="color:#1d1520;font-weight:700;text-decoration:none">{{ $p->key }} · {{ $p->title }}</a></td></tr>
            @endforeach
        </table>
    @endif
    @foreach (['overdue', 'blocked'] as $group)
        @continue($digest[$group]->isEmpty())
        <h2 style="{{ $h2 }}">{{ __('ui.digest.'.$group) }} · {{ $digest[$group]->count() }}</h2>
        <table role="presentation" width="100%" cellpadding="0" cellspacing="0">
            @foreach ($digest[$group] as $t)
                <tr>
                    <td style="{{ $row }}"><a href="{{ route('tasks.show', $t) }}" style="color:#1d1520;font-weight:700;text-decoration:none">{{ $t->code() }} {{ $t->title }}</a><br><span style="color:#6d6370;font-size:13px">{{ $t->project->title }} · {{ $t->assignee?->name ?? $t->department?->label() ?? '—' }}</span></td>
                    <td align="right" style="{{ $row }};white-space:nowrap;padding-left:12px;color:{{ $t->isOverdue() ? '#c0322b' : '#6d6370' }};font-weight:700">{{ $t->due_date ? local_date($t->due_date) : '' }}</td>
                </tr>
            @endforeach
        </table>
    @endforeach
    @if ($digest['no_next']->isNotEmpty())
        <h2 style="{{ $h2 }}">{{ __('ui.digest.no_next') }} · {{ $digest['no_next']->count() }}</h2>
        <table role="presentation" width="100%" cellpadding="0" cellspacing="0">
            @foreach ($digest['no_next'] as $p)
                <tr><td style="{{ $row }}"><a href="{{ route('projects.show', $p) }}" style="color:#1d1520;font-weight:700;text-decoration:none">{{ $p->key }} · {{ $p->title }}</a></td></tr>
            @endforeach
        </table>
    @endif

    @include('emails.partials.button', ['url' => url('/'), 'label' => __('ui.mail.open_app', ['product' => $brand['product']])])
@endsection
