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

    {{-- Time tracking --}}
    <section class="card">
        <h2 class="text-xl">{{ __('admin.time.title') }}</h2>
        <p class="mt-1 text-muted">{{ __('admin.time.lead') }}</p>
        <form method="POST" action="{{ route('admin.settings.time') }}" class="mt-4 flex flex-wrap items-end gap-3">
            @csrf
            <label class="flex min-h-11 items-center gap-2 font-semibold"><input type="hidden" name="enabled" value="0"><input type="checkbox" name="enabled" value="1" class="size-4 accent-[var(--brand)]" @checked(setting('time.enabled', true))>{{ __('admin.time.enabled') }}</label>
            <div><label class="label" for="lock_days">{{ __('admin.time.lock_days') }}</label><input class="field w-28" type="number" min="0" max="365" id="lock_days" name="lock_days" value="{{ setting('time.lock_days', 14) }}"></div>
            <div><label class="label" for="max_timer_hours">{{ __('admin.time.max_timer') }}</label><input class="field w-28" type="number" min="1" max="24" id="max_timer_hours" name="max_timer_hours" value="{{ setting('time.max_timer_hours', 12) }}"></div>
            <button class="btn-dark btn-sm">{{ __('ui.save') }}</button>
        </form>
        <p class="hint">{{ __('admin.time.hint') }}</p>
    </section>

    {{-- Microsoft 365 sync --}}
    <section class="card lg:col-span-2" id="entra">
        @php($last = $entra->lastRun())
        @php($report = session('entra_report'))
        <h2 class="flex items-center gap-2 text-xl">{!! icon_svg('refresh-cw', 'size-5') !!}{{ __('admin.entra.title') }}</h2>
        <p class="mt-1 text-muted">{{ __('admin.entra.lead') }}</p>
        @if ($entraMissing)
            <p class="mt-3 rounded-xl bg-soft p-3 text-sm">{{ __('admin.entra.not_configured') }}<br><strong>{{ __('admin.entra.missing', ['keys' => implode(', ', $entraMissing)]) }}</strong></p>
        @endif
        <dl class="mt-3 grid grid-cols-[auto_1fr] gap-x-4 gap-y-1 text-sm">
            <dt class="text-muted">{{ __('admin.mail.status') }}</dt>
            <dd @class(['font-semibold', 'text-ok' => $entra->enabled(), 'text-muted' => ! $entra->enabled()])>{{ $entra->enabled() ? __('admin.mail.on') : __('admin.entra.off') }}</dd>
            <dt class="text-muted">{{ __('admin.entra.last_run') }}</dt>
            <dd>
                @if ($last)
                    {{ local_dt($last['ran_at'] ?? null) }}
                    @if (! empty($last['error']))<span class="block font-semibold text-bad">{{ $last['error'] }}</span>
                    @else<span class="block text-muted">{{ __('admin.entra.summary', ['accounts' => $last['accounts'] ?? 0, 'eligible' => $last['eligible'] ?? 0, 'skipped' => $last['skipped'] ?? 0]) }}</span>@endif
                    @if (! empty($last['brake']) && empty($last['applied_deactivations']))<span class="block font-semibold text-warn">{{ __('admin.entra.brake', ['count' => count($last['deactivate'] ?? [])]) }}</span>@endif
                @else{{ __('admin.entra.never') }}@endif
            </dd>
        </dl>
        @error('entra')<p class="mt-3 rounded-xl bg-bad/10 p-3 text-sm font-semibold text-bad">{{ $message }}</p>@enderror

        @if ($report)
            <div class="mt-4 rounded-2xl border border-line p-4 text-sm">
                <p class="font-bold">@if ($report['dry_run']){{ __('admin.entra.dry_run_note') }} @endif{{ __('admin.entra.summary', ['accounts' => $report['accounts'], 'eligible' => $report['eligible'], 'skipped' => $report['skipped']]) }}</p>
                @foreach (['new_candidates', 'linked', 'email_updated', 'reactivate', 'deactivate', 'not_found'] as $key)
                    @if ($report[$key])
                        <details class="mt-2" @if (in_array($key, ['deactivate', 'new_candidates'])) open @endif>
                            <summary class="cursor-pointer font-bold">{{ __('admin.entra.report.'.$key) }} ({{ count($report[$key]) }})</summary>
                            <ul class="mt-1 list-disc ps-5 text-muted">@foreach ($report[$key] as $line)<li>{{ $line }}</li>@endforeach</ul>
                        </details>
                    @endif
                @endforeach
                @if ($report['brake'] && ! $report['applied_deactivations'])
                    <p class="mt-3 rounded-xl bg-warn/10 p-3 font-semibold text-warn">{{ __('admin.entra.brake', ['count' => count($report['deactivate'])]) }}</p>
                    @unless ($report['dry_run'])
                        <form method="POST" action="{{ route('admin.entra.run') }}" class="mt-2" onsubmit="return confirm(@js(__('admin.entra.confirm_force', ['count' => count($report['deactivate'])])))">
                            @csrf<input type="hidden" name="force" value="1"><button class="btn-danger btn-sm">{{ __('admin.entra.force') }}</button>
                        </form>
                    @endunless
                @endif
            </div>
        @endif

        <form method="POST" action="{{ route('admin.entra.settings') }}" class="mt-4 grid gap-3 sm:grid-cols-[auto_1fr]">
            @csrf
            <label class="flex items-center gap-2 font-semibold sm:self-start sm:pt-8"><input type="checkbox" name="enabled" value="1" class="size-4 accent-[var(--brand)]" @checked($entra->enabled())>{{ __('admin.entra.enabled') }}</label>
            <div>
                <label class="label" for="exclusions">{{ __('admin.entra.exclusions') }}</label>
                <textarea class="field min-h-20 py-2 font-mono text-sm" id="exclusions" name="exclusions" rows="3" placeholder="shared-*">{{ setting('entra_sync.exclusions') }}</textarea>
                <span class="hint">{{ __('admin.entra.exclusions_hint') }}</span>
            </div>
            <div class="sm:col-span-2"><button class="btn-dark btn-sm">{{ __('ui.save') }}</button></div>
        </form>
        @unless ($entraMissing)
            <div class="mt-4 flex flex-wrap gap-2 border-t border-line pt-4">
                <form method="POST" action="{{ route('admin.entra.run') }}">@csrf<input type="hidden" name="dry_run" value="1"><button class="btn btn-sm">{!! icon_svg('flask-conical', 'size-4') !!}{{ __('admin.entra.dry_run') }}</button></form>
                @if ($entra->enabled())
                    <form method="POST" action="{{ route('admin.entra.run') }}">@csrf<button class="btn-dark btn-sm">{!! icon_svg('refresh-cw', 'size-4') !!}{{ __('admin.entra.run_now') }}</button></form>
                @endif
                <a href="{{ route('admin.entra.pending') }}" class="btn btn-sm">{!! icon_svg('user-plus', 'size-4') !!}{{ __('admin.entra.pending_title') }} ({{ \App\Models\EntraCandidate::pending()->count() }})</a>
            </div>
            <p class="hint">{{ __('admin.entra.schedule_hint') }}</p>
        @endunless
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
