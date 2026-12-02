{{-- Builder → Stages: the order a request goes through, drag to reorder. --}}
<section x-show="tab === 'stages'" x-cloak class="mt-5 space-y-5">
    <p class="text-sm text-muted">{{ __('admin.builder.stages_lead') }}</p>
    <div class="flex gap-3 overflow-x-auto pb-3" x-init="sortable($el, () => d.stages, 'stages')">
        <template x-for="(s, i) in d.stages" :key="s._id">
            <div data-sort class="relative flex w-56 shrink-0 cursor-pointer flex-col rounded-2xl border bg-surface p-4 transition"
                :class="sel?.stage === i ? 'border-brand ring-2 ring-brand/30' : (issuesAt('stages.' + i).length ? 'border-bad/60' : 'border-line hover:border-ink/30')"
                @click="sel = { stage: i }" @keydown.enter="sel = { stage: i }" tabindex="0" role="button" :aria-label="tr(s.name) || s.key">
                <div class="flex items-center gap-2">
                    <span data-handle class="cursor-grab touch-none text-muted" title="{{ __('admin.builder.drag') }}">{!! icon_svg('grip-vertical', 'size-4') !!}</span>
                    <span class="flex size-7 items-center justify-center rounded-full text-xs font-extrabold"
                        :class="i === 0 || i === d.stages.length - 1 ? 'bg-brand text-on-brand' : 'bg-soft text-ink'" x-text="i + 1"></span>
                    <span x-show="s.ref.el || s.ref.en" class="tag truncate" x-text="tr(s.ref)"></span>
                </div>
                <p class="mt-2 line-clamp-2 font-bold" x-text="tr(s.name) || '—'"></p>
                <div class="mt-auto flex flex-wrap gap-1 pt-2">
                    <template x-for="o in s.owners" :key="o"><span class="tag" x-text="o === 'coordinator' ? @js(__('admin.builder.coordinator')) : dept(o).label"></span></template>
                </div>
                <span x-show="i < d.stages.length - 1" class="pointer-events-none absolute top-1/2 -right-3 text-muted" aria-hidden="true">{!! icon_svg('chevron-right', 'size-4') !!}</span>
            </div>
        </template>
        <button type="button" class="flex w-40 shrink-0 flex-col items-center justify-center gap-1 rounded-2xl border border-dashed border-line p-4 text-sm font-bold text-muted hover:border-brand hover:text-ink" @click="addStage()">
            {!! icon_svg('plus', 'size-5') !!}{{ __('admin.builder.add_stage') }}</button>
    </div>
    <p x-show="issuesAt('stages').some(i => i.path === 'stages')" class="text-sm text-bad" x-text="issuesAt('stages').find(i => i.path === 'stages')?.message"></p>

    <template x-if="stage">
        <div class="card max-w-3xl space-y-5">
            <div class="flex items-center justify-between gap-2">
                <p class="eyebrow">{{ __('admin.builder.stage') }} <span x-text="sel.stage + 1"></span></p>
                <div class="flex">
                    <button type="button" class="icon-btn hover:!text-bad" @click="removeStage(sel.stage)" aria-label="{{ __('admin.builder.remove') }}">{!! icon_svg('trash-2', 'size-4') !!}</button>
                    <button type="button" class="icon-btn" @click="sel = null" aria-label="{{ __('ui.close') }}">{!! icon_svg('x', 'size-4') !!}</button>
                </div>
            </div>
            <template x-for="issue in issuesAt('stages.' + sel.stage)"><p class="rounded-xl border border-bad/40 bg-bad/10 px-3 py-2 text-sm" x-text="issue.message"></p></template>
            @include('admin.builder._tr', ['m' => 'stage.name', 'label' => __('admin.builder.stage_name'), 'required' => true, 'input' => 'stageNameChanged(stage)'])
            @include('admin.builder._tr', ['m' => 'stage.ref', 'label' => __('admin.builder.stage_ref')])
            <div>
                <span class="label">{{ __('admin.builder.owners') }}<span class="hint">{{ __('admin.builder.owners_hint') }}</span></span>
                <div class="flex flex-wrap gap-1.5">
                    <button type="button" :class="stage.owners.includes('coordinator') ? 'chip-on' : 'chip'" @click="toggleOwner(stage, 'coordinator')" :aria-pressed="stage.owners.includes('coordinator')">{{ __('admin.builder.coordinator') }}</button>
                    <template x-for="dep in departments" :key="dep.key">
                        <button type="button" :class="stage.owners.includes(dep.key) ? 'chip-on' : 'chip'" @click="toggleOwner(stage, dep.key)" :aria-pressed="stage.owners.includes(dep.key)" x-text="dep.label"></button>
                    </template>
                </div>
            </div>
            <p class="text-sm text-muted">{{ __('admin.builder.key') }}: <span class="font-mono" x-text="stage.key"></span></p>
        </div>
    </template>
</section>
