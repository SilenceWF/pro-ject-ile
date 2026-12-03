@extends('layouts.app', ['title' => __('admin.builder.title').' · '.$process->label()])

@php
    $types = ['text' => 'type', 'textarea' => 'align-left', 'number' => 'hash', 'date' => 'calendar', 'choice' => 'circle-dot', 'multi' => 'list-checks'];
    $typeIcon = fn (string $expr) => collect($types)->map(fn ($icon, $t) => '<span x-show="'.$expr.' === \''.$t.'\'" class="contents">'.icon_svg($icon, 'size-4').'</span>')->implode('');
    $config = [
        'draft' => $draft, 'rev' => (int) $process->draft_rev, 'issues' => $issues, 'published' => $published,
        'departments' => $departments, 'openRequests' => $openRequests,
        'urls' => ['draft' => route('admin.processes.draft', $process), 'preview' => route('admin.processes.preview', $process)],
        'messages' => [
            'locale' => app()->getLocale(),
            'types' => collect(array_keys($types))->mapWithKeys(fn ($t) => [$t => __('admin.builder.types.'.$t)]),
            'decisions' => ['accepted' => ['el' => 'Αποδοχή', 'en' => 'Accepted'], 'accepted_with_changes' => ['el' => 'Αποδοχή με αλλαγές', 'en' => 'Accepted with changes'], 'rejected' => ['el' => 'Απόρριψη', 'en' => 'Rejected']],
            'option' => __('admin.builder.option'), 'newStep' => __('admin.builder.new_step'),
            'draft' => __('admin.builder.status.draft'), 'savedAt' => __('admin.builder.status.saved'), 'unsaved' => __('admin.builder.status.unsaved'),
            'saving' => __('admin.builder.status.saving'), 'saveError' => __('admin.builder.status.error'), 'conflict' => __('admin.builder.status.conflict'),
            'confirmStep' => __('admin.builder.confirm_step'), 'confirmFieldUsed' => __('admin.builder.confirm_field_used'), 'confirmDeptUsed' => __('admin.builder.confirm_dept_used'),
            'terminals' => ['end' => __('ui.flow.terminal.end'), 'close' => __('ui.flow.terminal.close')], 'oneNext' => __('admin.flow.one_next'),
        ],
    ];
@endphp

@section('content')
@include('admin._nav')
<div x-data="processBuilder(@js($config))" class="pb-24">
    {{-- Top bar --}}
    <a href="{{ route($process->isPublished() ? 'admin.processes.show' : 'admin.processes.index', $process->isPublished() ? $process : []) }}" class="text-sm font-bold text-muted hover:text-ink">← {{ $process->isPublished() ? $process->label() : __('admin.processes.title') }}</a>
    <div class="mt-2 flex flex-wrap items-end justify-between gap-3">
        <div class="min-w-0">
            <div class="flex flex-wrap items-center gap-2 text-[13px] text-muted">
                <span class="font-mono">{{ $process->key }}</span>
                @if ($process->isPublished())
                    <span>· {{ __('admin.builder.editing_from', ['v' => $process->currentVersion->version]) }}</span>
                @else
                    <span class="tag bg-brand/15 text-ink">{{ __('admin.builder.unpublished') }}</span>
                @endif
            </div>
            <h1 class="mt-1 truncate text-3xl sm:text-4xl" x-text="tr(d.name) || @js($process->key)">{{ $process->label() }}</h1>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            <span class="inline-flex min-h-9 items-center gap-1.5 text-sm text-muted" role="status" aria-live="polite">
                <span class="size-2 rounded-full" :class="{ 'bg-ok': status === 'saved', 'bg-brand animate-pulse': status === 'saving' || status === 'dirty', 'bg-bad': status === 'error' || status === 'conflict' }"></span>
                <span x-text="statusText"></span>
            </span>
            <button type="button" class="btn btn-sm" @click="showIssues = !showIssues" :class="issues.length ? '!border-bad/50 text-bad' : ''" :aria-expanded="showIssues">
                <span x-show="issues.length" class="contents">{!! icon_svg('triangle-alert', 'size-4') !!}</span>
                <span x-show="!issues.length" class="contents text-ok">{!! icon_svg('circle-check', 'size-4') !!}</span>
                <span x-text="issues.length ? @js(__('admin.builder.issues')).replace(':n', issues.length) : @js(__('admin.builder.no_issues'))"></span>
            </button>
            <button type="button" class="btn btn-sm" @click="openPreview()">{!! icon_svg('eye', 'size-4') !!}{{ __('admin.builder.preview') }}</button>
            <button type="button" class="btn-primary btn-sm" @click="$refs.publishDialog.showModal()" :disabled="status === 'conflict'">{!! icon_svg('rocket', 'size-4') !!}{{ __('admin.builder.publish') }}</button>
        </div>
    </div>

    <div x-show="status === 'conflict'" x-cloak class="mt-4 flex flex-wrap items-center gap-3 rounded-2xl border border-bad/40 bg-bad/10 p-4 text-sm">
        {!! icon_svg('triangle-alert', 'size-5 text-bad') !!}<span class="flex-1">{{ __('admin.builder.conflict_lead') }}</span>
        <button type="button" class="btn btn-sm" @click="window.location.reload()">{{ __('admin.builder.reload') }}</button>
    </div>

    @if ($errors->any())
        <div class="mt-4 rounded-2xl border border-bad/40 bg-bad/10 p-4 text-sm"><ul class="list-disc ps-5">@foreach ($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>
    @endif

    {{-- Problems --}}
    <div x-show="showIssues" x-collapse x-cloak class="mt-4">
        <div class="card !p-4">
            <p x-show="!issues.length" class="text-sm text-ok">{{ __('admin.builder.all_good') }}</p>
            <ul class="divide-y divide-line text-sm">
                <template x-for="(issue, i) in issues" :key="i">
                    <li><button type="button" class="flex w-full items-start gap-2 py-2 text-start hover:text-brand" @click="goTo(issue)">
                        <span class="mt-0.5 shrink-0 text-bad">{!! icon_svg('circle-alert', 'size-4') !!}</span><span x-text="issue.message"></span></button></li>
                </template>
            </ul>
        </div>
    </div>

    {{-- Tabs --}}
    <div class="mt-6 flex gap-1 overflow-x-auto border-b border-line" role="tablist" aria-label="{{ __('admin.builder.title') }}">
        @foreach (['form' => 'file-text', 'stages' => 'milestone', 'departments' => 'users', 'decisions' => 'gavel', 'general' => 'settings-2'] as $t => $icon)
            <button type="button" role="tab" :aria-selected="tab === '{{ $t }}'" @click="tab = '{{ $t }}'; sel = null"
                class="-mb-px inline-flex min-h-11 shrink-0 items-center gap-2 border-b-[3px] px-3 text-[15px] font-bold transition"
                :class="tab === '{{ $t }}' ? 'border-brand text-ink' : 'border-transparent text-muted hover:text-ink'">
                {!! icon_svg($icon, 'size-4') !!}{{ __('admin.builder.tabs.'.$t) }}
                <span x-show="issuesAt('{{ $t === 'form' ? 'steps' : ($t === 'general' ? '__general' : $t) }}').length {{ $t === 'general' ? "|| issues.some(i => ['key','name','numbering','title_field','color'].includes(i.path))" : '' }}" class="size-2 rounded-full bg-bad"></span>
            </button>
        @endforeach
    </div>

    @include('admin.builder.form')
    @include('admin.builder.stages')
    @include('admin.builder.departments')
    @include('admin.builder.decisions')
    @include('admin.builder.general')

    {{-- Preview --}}
    <div x-show="preview.open" x-cloak class="fixed inset-0 z-50 flex justify-end bg-black/40" @keydown.escape.window="preview.open = false" @click.self="preview.open = false">
        <div class="h-full w-full max-w-3xl overflow-y-auto bg-canvas p-4 shadow-2xl sm:p-6" role="dialog" aria-modal="true" aria-labelledby="preview-title" x-transition:enter="transition" x-transition:enter-start="translate-x-8 opacity-0">
            <div class="flex items-center justify-between gap-3">
                <div>
                    <p class="eyebrow">{{ __('admin.builder.preview') }}</p>
                    <h2 id="preview-title" class="text-2xl" x-text="tr(d.name)"></h2>
                </div>
                <button type="button" class="icon-btn" @click="preview.open = false" aria-label="{{ __('ui.close') }}">{!! icon_svg('x', 'size-5') !!}</button>
            </div>
            <p class="mt-2 rounded-xl bg-soft px-3 py-2 text-sm text-muted">{{ __('admin.builder.preview_lead') }}</p>
            <p x-show="preview.loading" class="mt-6 text-muted">…</p>
            <div x-html="preview.html"></div>
        </div>
    </div>

    {{-- Publish --}}
    <dialog x-ref="publishDialog" class="m-auto w-[min(32rem,calc(100vw-2rem))] rounded-2xl border border-line bg-surface p-0 text-ink backdrop:bg-black/40">
        <form method="POST" action="{{ route('admin.processes.publish', $process) }}" class="p-5 sm:p-6" @submit.prevent="publish($el)">
            @csrf
            <h2 class="text-2xl">{{ __('admin.builder.publish_title') }}</h2>
            <template x-if="issues.length">
                <p class="mt-3 rounded-xl border border-bad/40 bg-bad/10 p-3 text-sm" x-text="@js(__('admin.builder.publish_blocked')).replace(':n', issues.length)"></p>
            </template>
            @if ($process->isPublished())
                <p class="mt-2 text-muted">{{ __('admin.builder.publish_lead', ['v' => $process->currentVersion->version + 1]) }}</p>
                <ul class="mt-3 space-y-1 text-sm" x-show="changes">
                    <li x-show="changes?.fieldsAdded">+ <span x-text="changes?.fieldsAdded"></span> {{ __('admin.builder.changes.fields_added') }}</li>
                    <li x-show="changes?.fieldsRemoved">− <span x-text="changes?.fieldsRemoved"></span> {{ __('admin.builder.changes.fields_removed') }}</li>
                    <li x-show="changes?.stagesAdded">+ <span x-text="changes?.stagesAdded"></span> {{ __('admin.builder.changes.stages_added') }}</li>
                    <li x-show="changes?.stagesRemoved">− <span x-text="changes?.stagesRemoved"></span> {{ __('admin.builder.changes.stages_removed') }}</li>
                </ul>
                @if ($openRequests)
                    <p class="mt-3 rounded-xl bg-soft p-3 text-sm">{{ trans_choice('admin.builder.open_requests', $openRequests, ['n' => $openRequests, 'v' => $process->currentVersion->version]) }}</p>
                @endif
            @else
                <p class="mt-2 text-muted">{{ __('admin.builder.publish_first') }}</p>
                <label class="mt-3 flex items-center gap-2 font-semibold"><input type="checkbox" name="activate" value="1" checked class="size-4 accent-[var(--brand)]">{{ __('admin.builder.activate_now') }}</label>
            @endif
            <div class="mt-5 flex flex-wrap justify-end gap-2">
                <button type="button" class="btn btn-sm" @click="$refs.publishDialog.close()">{{ __('ui.cancel') }}</button>
                <button class="btn-primary btn-sm" :disabled="publishing || issues.length > 0">{!! icon_svg('rocket', 'size-4') !!}{{ __('admin.builder.publish') }}</button>
            </div>
        </form>
    </dialog>

    {{-- Discard or delete --}}
    <div class="mt-10 flex flex-wrap items-center gap-3 border-t border-line pt-5 text-sm text-muted">
        @if ($process->isPublished())
            <span>{{ __('admin.builder.discard_lead') }}</span>
            <form method="POST" action="{{ route('admin.processes.discard', $process) }}" onsubmit="return confirm(@js(__('admin.builder.confirm_discard')))">@csrf @method('DELETE')
                <button class="btn-danger btn-sm" @click="status = 'saved'">{!! icon_svg('undo-2', 'size-4') !!}{{ __('admin.builder.discard') }}</button></form>
        @else
            <span>{{ __('admin.builder.delete_lead') }}</span>
            <form method="POST" action="{{ route('admin.processes.destroy', $process) }}" onsubmit="return confirm(@js(__('admin.builder.confirm_delete')))">@csrf @method('DELETE')
                <button class="btn-danger btn-sm" @click="status = 'saved'">{!! icon_svg('trash-2', 'size-4') !!}{{ __('admin.builder.delete') }}</button></form>
        @endif
    </div>
</div>
@endsection
