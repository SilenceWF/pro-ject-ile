@extends('layouts.app', ['title' => __('admin.nav.settings')])

@section('content')
@include('admin._nav')
<h1 class="text-3xl sm:text-4xl">{{ __('admin.nav.settings') }}</h1>

<div class="mt-6 grid gap-6 lg:grid-cols-2">
    {{-- System check --}}
    <section class="card lg:col-span-2">
        <h2 class="text-xl">{{ __('admin.system.title') }}</h2>
        <p class="mt-1 text-muted">{{ __('admin.system.lead') }}</p>
        <ul class="mt-4 grid gap-x-6 gap-y-1 sm:grid-cols-2">
            @foreach ($system as $row)
                <li class="flex items-start gap-2 py-1">
                    <span @class(['mt-0.5', 'text-ok' => $row['ok'], 'text-warn' => ! $row['ok'] && ($row['optional'] ?? false), 'text-bad' => ! $row['ok'] && ! ($row['optional'] ?? false)])>{!! icon_svg($row['ok'] ? 'circle-check' : 'circle-alert', 'size-5') !!}</span>
                    <span><span class="font-semibold">{{ $row['label'] }}</span>@if ($row['detail'])<span class="block text-sm text-muted [overflow-wrap:anywhere]">{{ $row['detail'] }}</span>@endif</span>
                </li>
            @endforeach
        </ul>
    </section>

    {{-- Mail --}}
    <section class="card">
        <h2 class="text-xl">{{ __('admin.mail.title') }}</h2>
        <p class="mt-1 text-muted">{{ __('admin.mail.lead') }}</p>
        <dl class="mt-4 grid grid-cols-[8rem_1fr] gap-y-1 text-sm">
            <dt class="text-muted">{{ __('admin.mail.mailer') }}</dt><dd class="font-semibold">{{ $mail->mailer() }}</dd>
            <dt class="text-muted">{{ __('admin.mail.sender') }}</dt><dd class="font-semibold [overflow-wrap:anywhere]">{{ $mail->from() ?? '—' }}</dd>
            <dt class="text-muted">{{ __('admin.mail.status') }}</dt>
            <dd @class(['font-semibold', 'text-ok' => $mail->canSend(), 'text-warn' => ! $mail->canSend()])>{{ $mail->canSend() ? __('admin.mail.on') : ($mail->configured() ? __('admin.mail.off') : __('admin.mail.not_configured')) }}</dd>
        </dl>
        @if (! $mail->configured())
            <p class="mt-3 rounded-xl bg-soft p-3 text-sm">{{ __('admin.mail.setup_hint') }}</p>
        @else
            <div class="mt-4 flex flex-wrap gap-2">
                <form method="POST" action="{{ route('admin.settings.mail.test') }}">@csrf<button class="btn btn-sm">{!! icon_svg('send', 'size-4') !!}{{ __('admin.mail.test') }}</button></form>
                <form method="POST" action="{{ route('admin.settings.mail') }}" @if (! $mail->enabled()) onsubmit="return confirm(@js(__('admin.mail.confirm_enable')))" @endif>
                    @csrf<input type="hidden" name="enabled" value="{{ $mail->enabled() ? 0 : 1 }}">
                    <button class="{{ $mail->enabled() ? 'btn' : 'btn-primary' }} btn-sm">{{ $mail->enabled() ? __('admin.mail.disable') : __('admin.mail.enable') }}</button>
                </form>
            </div>
            <p class="hint">{{ __('admin.mail.hint') }}</p>
        @endif
    </section>

    {{-- Morning summary --}}
    <section class="card">
        <h2 class="text-xl">{{ __('admin.digest.title') }}</h2>
        <p class="mt-1 text-muted">{{ __('admin.digest.lead') }}</p>
        <form method="POST" action="{{ route('admin.settings.digest') }}" class="mt-4 flex flex-wrap items-end gap-3">
            @csrf
            <label class="flex min-h-11 items-center gap-2 font-semibold"><input type="hidden" name="enabled" value="0"><input type="checkbox" name="enabled" value="1" class="size-4 accent-[var(--brand)]" @checked(setting('digest.enabled', true))>{{ __('admin.digest.enabled') }}</label>
            <div><label class="label" for="time">{{ __('admin.digest.time') }}</label><input class="field" type="time" id="time" name="time" value="{{ setting('digest.time', '08:30') }}"></div>
            <button class="btn-dark btn-sm">{{ __('ui.save') }}</button>
        </form>
        <p class="hint">{{ __('admin.digest.hint') }}</p>
    </section>

    {{-- Logo --}}
    <section class="card">
        <h2 class="text-xl">{{ __('admin.logo.title') }}</h2>
        <p class="mt-1 text-muted">{{ __('admin.logo.lead') }}</p>
        <div class="mt-4 flex h-20 items-center justify-center rounded-xl bg-header px-4">
            @if ($logoUrl)<img src="{{ $logoUrl }}" alt="" class="max-h-14 max-w-full object-contain">@else<span class="text-white/70">{{ __('admin.logo.none') }}</span>@endif
        </div>
        <form method="POST" action="{{ route('admin.settings.logo') }}" enctype="multipart/form-data" class="mt-3 flex flex-wrap gap-2">
            @csrf<input type="file" name="logo" accept=".svg,.png,.jpg,.jpeg,.webp" required class="field max-w-xs py-2 text-sm"><button class="btn btn-sm">{{ __('admin.logo.upload') }}</button>
        </form>
        <p class="hint">{{ __('admin.logo.hint') }}</p>
        @if ($logoUrl)
            <form method="POST" action="{{ route('admin.settings.logo.remove') }}" class="mt-2" onsubmit="return confirm(@js(__('admin.logo.confirm_remove')))">@csrf @method('DELETE')<button class="text-sm font-bold text-bad underline">{{ __('admin.logo.remove') }}</button></form>
        @endif
    </section>

    {{-- Favicon --}}
    <section class="card">
        <h2 class="text-xl">{{ __('admin.favicon.title') }}</h2>
        <p class="mt-1 text-muted">{{ __('admin.favicon.lead') }}</p>
        <div class="mt-4 flex items-center gap-3">
            @if ($faviconUrl)
                <span class="flex size-12 items-center justify-center rounded-lg bg-white"><img src="{{ $faviconUrl }}" alt="" class="size-8"></span>
                <span class="flex size-12 items-center justify-center rounded-lg bg-[#202124]"><img src="{{ $faviconUrl }}" alt="" class="size-8"></span>
            @else<span class="text-sm text-muted">{{ __('admin.favicon.none') }}</span>@endif
        </div>
        <form method="POST" action="{{ route('admin.settings.favicon') }}" enctype="multipart/form-data" class="mt-3 flex flex-wrap gap-2">
            @csrf<input type="file" name="favicon" accept=".ico,.png,.svg" required class="field max-w-xs py-2 text-sm"><button class="btn btn-sm">{{ __('admin.logo.upload') }}</button>
        </form>
        @if ($faviconUrl)
            <form method="POST" action="{{ route('admin.settings.favicon.remove') }}" class="mt-2">@csrf @method('DELETE')<button class="text-sm font-bold text-bad underline">{{ __('admin.favicon.remove') }}</button></form>
        @endif
    </section>

    {{-- Company pack --}}
    <section class="card">
        <h2 class="text-xl">{{ __('admin.settings.pack') }}</h2>
        <p class="mt-1 text-muted">{{ __('admin.settings.pack_lead') }}</p>
        <p class="mt-2 text-sm"><span class="text-muted">{{ __('admin.settings.pack_current') }}:</span> <b>{{ setting('pack.slug') }}</b> v{{ setting('pack.version') }} · {{ local_dt(setting('pack.installed_at')) }}</p>
        <form method="POST" action="{{ route('admin.settings.pack') }}" enctype="multipart/form-data" class="mt-3 flex flex-wrap gap-2">
            @csrf<input type="file" name="pack" accept=".zip" required class="field max-w-xs py-2 text-sm"><button class="btn btn-sm">{{ __('admin.logo.upload') }}</button>
        </form>
    </section>

    {{-- Audit integrity --}}
    <section class="card">
        <h2 class="text-xl">{{ __('admin.settings.integrity') }}</h2>
        <p class="mt-1 text-muted">{{ __('admin.settings.integrity_lead') }}</p>
        <p @class(['mt-4 flex items-center gap-2 font-semibold', 'text-ok' => ! $brokenLink, 'text-bad' => $brokenLink])>
            {!! icon_svg($brokenLink ? 'shield-alert' : 'shield-check', 'size-5') !!}{{ $brokenLink ? __('admin.settings.integrity_broken', ['id' => $brokenLink]) : __('admin.settings.integrity_ok') }}
        </p>
    </section>
</div>
@endsection
