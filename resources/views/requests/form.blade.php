@extends('layouts.app', ['title' => $def->name()])

@section('content')
@php
    $steps = $def->steps();
    $js = [];
    foreach ($steps as $i => $step) {
        foreach ($step['fields'] as $f) {
            $js[] = ['key' => $f['key'], 'type' => $f['type'], 'required' => $f['required'], 'when' => $f['when'], 'step' => $i, 'label' => loc($f['label'])];
        }
    }
@endphp
<div class="mx-auto max-w-3xl" x-data="requestForm(@js(['key' => $process->key, 'fields' => $js, 'steps' => count($steps), 'old' => old('data', []), 'messages' => ['missing' => __('ui.request.missing'), 'confirmClear' => __('ui.request.confirm_clear')]]))">
    <a href="{{ route('requests.index') }}" class="text-sm font-bold text-muted hover:text-ink">← {{ __('ui.nav.requests') }}</a>
    <h1 class="mt-2 text-3xl sm:text-4xl">{{ $def->name() }}</h1>
    <p class="mt-2 text-muted">{{ $def->description() ?: __('ui.request.form_lead') }} {{ __('ui.request.form_required') }}</p>

    <div class="mt-6 flex gap-1.5 overflow-x-auto" role="tablist" aria-label="{{ __('ui.request.steps') }}">
        @foreach ($steps as $i => $step)
            <button type="button" @click="go({{ $i }})" role="tab" :aria-selected="step === {{ $i }}"
                class="min-h-11 flex-1 shrink-0 border-t-4 pt-2 text-start text-sm"
                :class="step === {{ $i }} ? 'border-brand font-bold text-ink' : (done({{ $i }}) ? 'border-header text-ink dark:border-muted' : 'border-line text-muted')">
                {{ $i + 1 }}. {{ loc($step['name']) }}
            </button>
        @endforeach
    </div>

    <form method="POST" action="{{ route('requests.store', $process) }}" enctype="multipart/form-data" class="mt-6" @submit="submit($event)" novalidate>
        @csrf
        @foreach ($steps as $i => $step)
            <section x-show="step === {{ $i }}" @if ($i > 0) x-cloak @endif class="card space-y-5">
                <div class="grid gap-x-4 gap-y-5 sm:grid-cols-2">
                @foreach ($step['fields'] as $f)
                    @php($k = $f['key'])
                    <div x-show="applies('{{ $k }}')" @class(['sm:col-span-2' => ! $f['half'] || in_array($f['type'], ['multi', 'choice', 'textarea'], true)])
                        :class="missing.includes('{{ $k }}') && 'rounded-xl outline-2 outline-offset-4 outline-bad'" id="f-{{ $k }}">
                        @if (in_array($f['type'], ['choice', 'multi'], true))
                            <fieldset>
                                <legend class="label">{{ loc($f['label']) }}@if ($f['required']) <span class="text-brand">*</span>@endif
                                    @if ($f['hint'])<span class="hint">{{ loc($f['hint']) }}</span>@endif</legend>
                                <div class="flex flex-wrap gap-2">
                                    @foreach ($f['options'] as $o)
                                        <label class="cursor-pointer">
                                            @if ($f['type'] === 'multi')
                                                <input type="checkbox" name="data[{{ $k }}][]" value="{{ $o['value'] }}" x-model="data['{{ $k }}']" :disabled="!applies('{{ $k }}')" class="peer sr-only">
                                            @else
                                                <input type="radio" name="data[{{ $k }}]" value="{{ $o['value'] }}" x-model="data['{{ $k }}']" :disabled="!applies('{{ $k }}')" class="peer sr-only"
                                                    @click="if (data['{{ $k }}'] === @js($o['value'])) $nextTick(() => data['{{ $k }}'] = '')">
                                            @endif
                                            <span class="chip peer-checked:border-header peer-checked:bg-header peer-checked:text-white peer-focus-visible:ring-3 peer-focus-visible:ring-brand dark:peer-checked:border-brand dark:peer-checked:bg-brand dark:peer-checked:text-on-brand">{{ loc($o['label']) }}</span>
                                        </label>
                                    @endforeach
                                </div>
                            </fieldset>
                        @else
                            <label class="label" for="i-{{ $k }}">{{ loc($f['label']) }}@if ($f['required']) <span class="text-brand">*</span>@endif
                                @if ($f['hint'])<span class="hint">{{ loc($f['hint']) }}</span>@endif</label>
                            @if ($f['type'] === 'textarea')
                                <textarea id="i-{{ $k }}" name="data[{{ $k }}]" x-model="data['{{ $k }}']" :disabled="!applies('{{ $k }}')" rows="4" maxlength="10000" class="field min-h-28 py-2.5"></textarea>
                            @else
                                <input id="i-{{ $k }}" name="data[{{ $k }}]" x-model="data['{{ $k }}']" :disabled="!applies('{{ $k }}')" class="field"
                                    type="{{ $f['type'] === 'date' ? 'date' : 'text' }}" @if ($f['type'] === 'number') inputmode="decimal" @endif maxlength="255">
                            @endif
                        @endif
                        @error('data.'.$k)<p class="mt-1 text-sm font-semibold text-bad">{{ $message }}</p>@enderror
                    </div>
                @endforeach
                </div>
                @if ($loop->last && $def->allowsAttachments())
                    <div x-data="{ n: 0 }">
                        <span class="label">{{ __('ui.request.attachments') }}<span class="hint">{{ __('ui.request.attachments_hint') }}</span></span>
                        <label class="flex cursor-pointer flex-col items-center justify-center gap-1 rounded-xl border border-dashed border-line px-4 py-5 text-center text-sm text-muted hover:border-brand">
                            {!! icon_svg('paperclip', 'size-5') !!}
                            <span x-text="n ? @js(__('ui.attachments.selected')).replace(':count', n) : @js(__('ui.attachments.choose'))"></span>
                            <input type="file" name="files[]" multiple class="sr-only" @change="n = $event.target.files.length">
                        </label>
                    </div>
                @endif
            </section>
        @endforeach

        <div class="mt-5 flex flex-wrap items-center gap-2">
            <button type="button" class="btn" x-show="step > 0" x-cloak @click="go(step - 1)">{!! icon_svg('arrow-left', 'size-4') !!}{{ __('ui.request.back') }}</button>
            <button type="button" class="btn-dark" x-show="step < {{ count($steps) - 1 }}" @click="next()">{{ __('ui.request.next') }}{!! icon_svg('arrow-right', 'size-4') !!}</button>
            <button class="btn-primary">{!! icon_svg('send', 'size-4') !!}{{ __('ui.request.submit') }}</button>
            <button type="button" class="btn-ghost btn-sm ms-auto" @click="clear()">{{ __('ui.request.clear') }}</button>
        </div>
        <p class="hint">{{ __('ui.request.draft_hint') }}</p>
    </form>
</div>
@endsection
