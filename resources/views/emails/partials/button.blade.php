{{-- A button that works in Outlook too, and the link written out for when it does not. --}}
<table role="presentation" cellpadding="0" cellspacing="0" style="margin:24px 0 0"><tr>
    <td style="background:{{ $brand['primary'] }};border-radius:10px">
        <a href="{{ $url }}" style="display:inline-block;padding:12px 22px;color:{{ $brand['on_primary'] }};font-weight:800;font-size:15px;text-decoration:none">{{ $label }}</a>
    </td>
</tr></table>
<p style="margin:14px 0 0;font-size:12px;line-height:1.5;color:#8a808c">{{ __('ui.mail.fallback') }}<br><a href="{{ $url }}" style="color:#8a808c;word-break:break-all">{{ $url }}</a></p>
