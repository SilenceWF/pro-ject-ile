@extends('layouts.app', ['title' => __('admin.builder.new')])

@section('content')
@include('admin._nav')
<a href="{{ route('admin.processes.index') }}" class="text-sm font-bold text-muted hover:text-ink">← {{ __('admin.processes.title') }}</a>
<h1 class="mt-2 text-3xl sm:text-4xl">{{ __('admin.builder.new') }}</h1>
<p class="mt-2 max-w-2xl text-muted">{{ __('admin.builder.new_lead') }}</p>

<form method="POST" action="{{ route('admin.processes.store') }}" class="card mt-6 max-w-2xl space-y-5"
    x-data="{ el: @js(old('name_el', '')), key: @js(old('key', '')), touched: {{ old('key') ? 'true' : 'false' }}, slug: window.processKeySlug }"
    x-effect="if (!touched) key = slug(el)">
    @csrf
    <div class="grid gap-4 sm:grid-cols-2">
        <div>
            <label class="label" for="name_el">{{ __('admin.builder.name') }} (ΕΛ) <span class="text-brand">*</span></label>
            <input id="name_el" name="name_el" x-model="el" required maxlength="120" class="field" placeholder="{{ __('admin.builder.name_placeholder') }}">
            @error('name_el')<p class="mt-1 text-sm font-semibold text-bad">{{ $message }}</p>@enderror
        </div>
        <div>
            <label class="label" for="name_en">{{ __('admin.builder.name') }} (EN)</label>
            <input id="name_en" name="name_en" value="{{ old('name_en') }}" maxlength="120" class="field">
        </div>
    </div>
    <div>
        <label class="label" for="key">{{ __('admin.builder.key') }}<span class="hint">{{ __('admin.builder.process_key_hint') }}</span></label>
        <input id="key" name="key" x-model="key" @input="touched = true" required maxlength="40" pattern="[a-z0-9][a-z0-9_\-]*" class="field font-mono" spellcheck="false" autocapitalize="off">
        @error('key')<p class="mt-1 text-sm font-semibold text-bad">{{ $message }}</p>@enderror
    </div>
    <fieldset>
        <legend class="label">{{ __('admin.builder.start_from') }}</legend>
        <div class="grid gap-2 sm:grid-cols-2">
            <label class="flex cursor-pointer items-start gap-3 rounded-xl border border-line p-3 has-checked:border-brand has-checked:bg-brand/5">
                <input type="radio" name="from" value="" checked class="mt-1 size-4 accent-[var(--brand)]">
                <span><b class="block">{{ __('admin.builder.blank') }}</b><span class="text-sm text-muted">{{ __('admin.builder.blank_hint') }}</span></span>
            </label>
            @foreach ($processes as $p)
                <label class="flex cursor-pointer items-start gap-3 rounded-xl border border-line p-3 has-checked:border-brand has-checked:bg-brand/5">
                    <input type="radio" name="from" value="{{ $p->key }}" @checked(old('from') === $p->key) class="mt-1 size-4 accent-[var(--brand)]">
                    <span><b class="block">{{ __('admin.builder.copy_of', ['name' => $p->label()]) }}</b><span class="text-sm text-muted">{{ $p->key }} · v{{ $p->currentVersion?->version }}</span></span>
                </label>
            @endforeach
        </div>
    </fieldset>
    <button class="btn-primary">{!! icon_svg('arrow-right', 'size-4') !!}{{ __('admin.builder.create') }}</button>
</form>
@endsection
