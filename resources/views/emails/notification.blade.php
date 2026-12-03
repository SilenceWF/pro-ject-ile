{{-- One notification: what happened, the key facts, a button. $mail from AppNotification::mailData(). --}}
@extends('emails.layout', ['reason' => $mail['reason'] ?? null, 'preheader' => $mail['preheader'] ?? null])

@section('content')
    <div style="font-size:12px;font-weight:800;letter-spacing:.8px;color:{{ $brand['primary'] }};text-transform:uppercase">{{ $mail['eyebrow'] }}</div>
    <h1 style="margin:8px 0 6px;font-size:22px;line-height:1.3;color:#1d1520;font-weight:800">{{ $mail['title'] }}</h1>
    @if (! empty($mail['intro']))
        <p style="margin:0 0 20px;font-size:15px;line-height:1.55;color:#4a4050">{{ $mail['intro'] }}</p>
    @endif

    @if (! empty($mail['quote']))
        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin:0 0 20px"><tr>
            <td style="border-left:4px solid {{ $brand['primary'] }};background:#faf6f3;padding:12px 16px;font-size:14px;line-height:1.55;color:#3a3040">{!! nl2br(e($mail['quote'])) !!}</td>
        </tr></table>
    @endif

    @if (! empty($mail['facts']))
        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="border:1px solid #ebe4e8;border-radius:10px;border-collapse:separate;font-size:14px">
            @foreach ($mail['facts'] as $fact)
                <tr>
                    <td style="padding:10px 14px;color:#6d6370;width:34%;vertical-align:top;{{ $loop->last ? '' : 'border-bottom:1px solid #f1ecef;' }}">{{ $fact['label'] }}</td>
                    <td style="padding:10px 14px;color:#1d1520;{{ ! empty($fact['strong']) ? 'font-weight:700;' : '' }}{{ $loop->last ? '' : 'border-bottom:1px solid #f1ecef;' }}">{{ $fact['value'] }}</td>
                </tr>
            @endforeach
        </table>
    @endif

    @include('emails.partials.button', ['url' => $mail['url'], 'label' => $mail['button']])
@endsection
