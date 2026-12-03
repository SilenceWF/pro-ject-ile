@extends('wiki.layout', ['title' => $page ? __('ui.edit').': '.$page->title : __('wiki.new_page')])

@php
    $config = [
        'title' => $page?->title ?? '', 'body' => $page?->body ?? \App\Wiki\Document::empty(), 'base' => $page?->revision ?? 0,
        'saveUrl' => $page ? route('wiki.update', [$space, $page->slug]) : route('wiki.store', $space), 'method' => $page ? 'PUT' : 'POST',
        'uploadUrl' => route('wiki.upload', $space), 'titlesUrl' => route('wiki.titles'), 'parentId' => $parent?->id, 'pageId' => $page?->id,
        'draftKey' => 'wiki-draft:'.$space->key.':'.($page?->id ?? 'new:'.($parent?->id ?? 0)),
        'messages' => [
            'placeholder' => __('wiki.editor.placeholder'), 'content' => __('wiki.editor.content'), 'linkPrompt' => __('wiki.editor.link_prompt'),
            'uploading' => __('wiki.editor.uploading'), 'uploadFailed' => __('wiki.editor.upload_failed'), 'titleRequired' => __('wiki.editor.title_required'),
            'saveFailed' => __('wiki.error'), 'checkbox' => __('wiki.editor.checkbox'),
        ],
    ];
    $tb = 'inline-flex size-9 shrink-0 items-center justify-center rounded-lg text-muted hover:bg-soft hover:text-ink disabled:opacity-30';
@endphp

@section('wiki')
<div x-data="wikiEditor(@js($config))" class="wiki-editor">
    <div class="flex flex-wrap items-center justify-between gap-2">
        <p class="text-sm text-muted">
            @if ($page){{ __('wiki.editing', ['n' => $page->revision]) }}@else{{ $parent ? __('wiki.new_under', ['title' => $parent->title]) : __('wiki.new_page') }}@endif
        </p>
        <div class="flex gap-2">
            <a href="{{ $page ? $page->url() : route('wiki.space', $space) }}" class="btn btn-sm" @click="dropDraft()">{{ __('ui.cancel') }}</a>
            <button type="button" class="btn-primary btn-sm" @click="save()" :disabled="saving">{!! icon_svg('save', 'size-4') !!}{{ __('ui.save') }}</button>
        </div>
    </div>

    <template x-if="draft">
        <div class="mt-3 flex flex-wrap items-center gap-2 rounded-xl border border-brand/40 bg-brand/10 p-3 text-sm">
            <span class="flex-1">{{ __('wiki.editor.draft_found') }}</span>
            <button type="button" class="btn btn-sm" @click="useDraft()">{{ __('wiki.editor.use_draft') }}</button>
            <button type="button" class="btn-ghost btn-sm" @click="dropDraft()">{{ __('wiki.editor.drop_draft') }}</button>
        </div>
    </template>
    <template x-if="conflict">
        <div class="mt-3 rounded-xl border border-bad/40 bg-bad/10 p-3 text-sm">
            <p class="font-semibold" x-text="conflict"></p>
            <p class="mt-1">{{ __('wiki.editor.conflict_help') }}</p>
            @if ($page)<a href="{{ route('wiki.history', [$space, $page->slug]) }}" target="_blank" class="mt-2 inline-block font-bold underline">{{ __('wiki.editor.see_changes') }}</a>@endif
        </div>
    </template>

    <input x-model="title" class="mt-4 w-full border-0 bg-transparent p-0 text-3xl font-extrabold text-ink outline-none placeholder:text-muted/60 sm:text-4xl" placeholder="{{ __('wiki.editor.title') }}" aria-label="{{ __('wiki.editor.title') }}" maxlength="200">

    {{-- Toolbar --}}
    <div class="sticky top-0 z-20 mt-4 flex flex-wrap items-center gap-0.5 rounded-2xl border border-line bg-surface/95 p-1 backdrop-blur" role="toolbar" aria-label="{{ __('wiki.editor.toolbar') }}">
        <select class="field min-h-9 w-auto py-0 text-sm" aria-label="{{ __('wiki.editor.style') }}"
            @change="const v = $event.target.value; v === 'p' ? run('setParagraph') : run('toggleHeading', { level: +v })"
            :value="(tick, is('heading', { level: 2 }) ? '2' : is('heading', { level: 3 }) ? '3' : is('heading', { level: 4 }) ? '4' : 'p')">
            <option value="p">{{ __('wiki.editor.paragraph') }}</option>
            <option value="2">{{ __('wiki.editor.heading', ['n' => 1]) }}</option>
            <option value="3">{{ __('wiki.editor.heading', ['n' => 2]) }}</option>
            <option value="4">{{ __('wiki.editor.heading', ['n' => 3]) }}</option>
        </select>
        <span class="mx-1 h-6 w-px bg-line"></span>
        @foreach ([['bold', 'toggleBold', 'bold'], ['italic', 'toggleItalic', 'italic'], ['underline', 'toggleUnderline', 'underline'], ['strike', 'toggleStrike', 'strikethrough'], ['code', 'toggleCode', 'code']] as [$mark, $cmd, $icon])
            <button type="button" class="{{ $tb }}" :class="is('{{ $mark }}') && '!bg-header !text-white dark:!bg-brand dark:!text-on-brand'" @click="run('{{ $cmd }}')" title="{{ __('wiki.editor.'.$mark) }}" aria-label="{{ __('wiki.editor.'.$mark) }}" :aria-pressed="is('{{ $mark }}')">{!! icon_svg($icon, 'size-4') !!}</button>
        @endforeach
        <span class="mx-1 h-6 w-px bg-line"></span>
        @foreach ([['bulletList', 'toggleBulletList', 'list'], ['orderedList', 'toggleOrderedList', 'list-ordered'], ['taskList', 'toggleTaskList', 'list-checks'], ['blockquote', 'toggleBlockquote', 'quote'], ['codeBlock', 'toggleCodeBlock', 'square-code']] as [$node, $cmd, $icon])
            <button type="button" class="{{ $tb }}" :class="is('{{ $node }}') && '!bg-header !text-white dark:!bg-brand dark:!text-on-brand'" @click="run('{{ $cmd }}')" title="{{ __('wiki.editor.'.$node) }}" aria-label="{{ __('wiki.editor.'.$node) }}" :aria-pressed="is('{{ $node }}')">{!! icon_svg($icon, 'size-4') !!}</button>
        @endforeach
        <button type="button" class="{{ $tb }}" @click="run('setHorizontalRule')" title="{{ __('wiki.editor.rule') }}" aria-label="{{ __('wiki.editor.rule') }}">{!! icon_svg('minus', 'size-4') !!}</button>
        <span class="mx-1 h-6 w-px bg-line"></span>
        <button type="button" class="{{ $tb }}" :class="is('link') && '!bg-header !text-white dark:!bg-brand dark:!text-on-brand'" @click="link()" title="{{ __('wiki.editor.link') }}" aria-label="{{ __('wiki.editor.link') }}">{!! icon_svg('link', 'size-4') !!}</button>
        <button type="button" class="{{ $tb }}" @click="picker.open = true; picker.q = ''; pick(); $nextTick(() => $refs.pickq.focus())" title="{{ __('wiki.editor.page_link') }}" aria-label="{{ __('wiki.editor.page_link') }}">{!! icon_svg('file-symlink', 'size-4') !!}</button>
        <label class="{{ $tb }} cursor-pointer" title="{{ __('wiki.editor.image') }}" aria-label="{{ __('wiki.editor.image') }}">{!! icon_svg('image-plus', 'size-4') !!}<input type="file" class="sr-only" @change="upload($event)"></label>
        <button type="button" class="{{ $tb }}" @click="run('insertTable', { rows: 3, cols: 3, withHeaderRow: true })" title="{{ __('wiki.editor.table') }}" aria-label="{{ __('wiki.editor.table') }}">{!! icon_svg('table', 'size-4') !!}</button>
        <template x-if="inTable">
            <span class="flex items-center gap-0.5">
                <span class="mx-1 h-6 w-px bg-line"></span>
                <button type="button" class="{{ $tb }}" @click="run('addRowAfter')" title="{{ __('wiki.editor.add_row') }}" aria-label="{{ __('wiki.editor.add_row') }}">{!! icon_svg('between-horizontal-start', 'size-4') !!}</button>
                <button type="button" class="{{ $tb }}" @click="run('addColumnAfter')" title="{{ __('wiki.editor.add_col') }}" aria-label="{{ __('wiki.editor.add_col') }}">{!! icon_svg('between-vertical-start', 'size-4') !!}</button>
                <button type="button" class="{{ $tb }}" @click="run('deleteRow')" title="{{ __('wiki.editor.del_row') }}" aria-label="{{ __('wiki.editor.del_row') }}">{!! icon_svg('rows-3', 'size-4') !!}</button>
                <button type="button" class="{{ $tb }}" @click="run('deleteColumn')" title="{{ __('wiki.editor.del_col') }}" aria-label="{{ __('wiki.editor.del_col') }}">{!! icon_svg('columns-3', 'size-4') !!}</button>
                <button type="button" class="{{ $tb }} hover:!text-bad" @click="run('deleteTable')" title="{{ __('wiki.editor.del_table') }}" aria-label="{{ __('wiki.editor.del_table') }}">{!! icon_svg('trash-2', 'size-4') !!}</button>
            </span>
        </template>
        <span class="ms-auto flex">
            <button type="button" class="{{ $tb }}" @click="run('undo')" :disabled="!can('undo')" title="{{ __('wiki.editor.undo') }}" aria-label="{{ __('wiki.editor.undo') }}">{!! icon_svg('undo-2', 'size-4') !!}</button>
            <button type="button" class="{{ $tb }}" @click="run('redo')" :disabled="!can('redo')" title="{{ __('wiki.editor.redo') }}" aria-label="{{ __('wiki.editor.redo') }}">{!! icon_svg('redo-2', 'size-4') !!}</button>
        </span>
    </div>

    <div class="card mt-3 sm:!p-8"><div x-ref="editor"></div></div>
    <p class="hint mt-2">{{ __('wiki.editor.hint') }}</p>

    @if ($page)
        <input x-model="summary" class="field mt-4 max-w-2xl" maxlength="255" placeholder="{{ __('wiki.editor.summary') }}" aria-label="{{ __('wiki.editor.summary') }}">
    @endif
    <div class="mt-4 flex gap-2">
        <button type="button" class="btn-primary" @click="save()" :disabled="saving">{!! icon_svg('save', 'size-4') !!}{{ __('ui.save') }}</button>
    </div>

    {{-- Link to a page --}}
    <div x-show="picker.open" x-cloak class="fixed inset-0 z-50 flex items-start justify-center bg-black/40 p-4 pt-[12vh]" @click.self="picker.open = false" @keydown.escape.window="picker.open = false">
        <div class="w-full max-w-lg rounded-2xl border border-line bg-surface p-4 shadow-2xl" role="dialog" aria-modal="true" aria-label="{{ __('wiki.editor.page_link') }}">
            <input x-ref="pickq" x-model="picker.q" @input.debounce.250ms="pick()" class="field" placeholder="{{ __('wiki.editor.find_page') }}" aria-label="{{ __('wiki.editor.find_page') }}">
            <ul class="mt-2 max-h-80 divide-y divide-line overflow-y-auto">
                <template x-for="p in picker.results" :key="p.url">
                    <li><button type="button" class="flex w-full flex-col px-2 py-2 text-start hover:bg-soft" @click="insertPage(p)"><span class="font-semibold" x-text="p.title"></span><span class="text-[13px] text-muted" x-text="p.space"></span></button></li>
                </template>
                <li x-show="!picker.results.length" class="px-2 py-3 text-sm text-muted">{{ __('wiki.editor.no_match') }}</li>
            </ul>
        </div>
    </div>
</div>
@endsection
