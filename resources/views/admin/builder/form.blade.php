{{-- Builder → Form: steps, fields (drag between steps) and the field inspector. --}}
<section x-show="tab === 'form'" class="mt-5 grid items-start gap-5 lg:grid-cols-[minmax(0,1fr)_400px]">
    <div class="min-w-0 space-y-4">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <p class="text-sm text-muted">{{ __('admin.builder.form_lead') }}</p>
            <button type="button" class="btn-ghost btn-sm" @click="showMatrix = !showMatrix" :aria-expanded="showMatrix">{!! icon_svg('table', 'size-4') !!}{{ __('admin.builder.matrix') }}</button>
        </div>

        {{-- Who sees what --}}
        <div x-show="showMatrix" x-collapse x-cloak>
            <div class="card overflow-x-auto !p-0">
                <table class="table-clean min-w-max text-sm">
                    <thead><tr>
                        <th class="sticky left-0 bg-surface">{{ __('admin.builder.field') }}</th>
                        <th class="text-center">{{ __('admin.builder.coordinator_requester') }}</th>
                        <template x-for="dep in d.departments" :key="dep.key"><th class="text-center" x-text="dept(dep.key).label"></th></template>
                    </tr></thead>
                    <tbody>
                        <template x-for="x in allFields" :key="x.f._id">
                            <tr class="cursor-pointer hover:bg-soft" @click="select(x.si, x.fi); showMatrix = false">
                                <td class="sticky left-0 bg-surface font-semibold" x-text="tr(x.f.label) || x.f.key"></td>
                                <td class="text-center text-ok">✓</td>
                                <template x-for="dep in d.departments" :key="dep.key"><td class="text-center" :class="sees(x.f, dep.key) ? 'text-ok' : 'text-muted/50'" x-text="sees(x.f, dep.key) ? '✓' : '—'"></td></template>
                            </tr>
                        </template>
                    </tbody>
                </table>
                <p x-show="!d.departments.length" class="p-4 text-sm text-muted">{{ __('admin.builder.matrix_no_departments') }}</p>
            </div>
        </div>

        <template x-for="(step, si) in d.steps" :key="step._id">
            <div class="card !p-4 sm:!p-5" :class="issuesAt('steps.' + si).length && '!border-bad/50'" @click="stepSel = si">
                <div class="flex flex-wrap items-center gap-2">
                    <span class="flex size-8 shrink-0 items-center justify-center rounded-full bg-header text-sm font-extrabold text-white dark:bg-brand dark:text-on-brand" x-text="si + 1"></span>
                    <input x-model="step.name.el" class="field min-h-10 flex-1 basis-48 font-bold" placeholder="{{ __('admin.builder.step_name') }}" aria-label="{{ __('admin.builder.step_name') }} (ΕΛ)">
                    <input x-model="step.name.en" class="field min-h-10 flex-1 basis-40 text-sm" placeholder="English" aria-label="{{ __('admin.builder.step_name') }} (EN)">
                    <div class="flex">
                        <button type="button" class="icon-btn" @click.stop="moveStep(si, -1)" :disabled="si === 0" aria-label="{{ __('admin.builder.move_up') }}">{!! icon_svg('chevron-up', 'size-4') !!}</button>
                        <button type="button" class="icon-btn" @click.stop="moveStep(si, 1)" :disabled="si === d.steps.length - 1" aria-label="{{ __('admin.builder.move_down') }}">{!! icon_svg('chevron-down', 'size-4') !!}</button>
                        <button type="button" class="icon-btn hover:!text-bad" @click.stop="removeStep(si)" aria-label="{{ __('admin.builder.remove_step') }}">{!! icon_svg('trash-2', 'size-4') !!}</button>
                    </div>
                </div>

                <div class="mt-3 grid min-h-14 gap-2 sm:grid-cols-2" :data-step="si" x-init="sortable($el, (el) => d.steps[+el.dataset.step].fields, 'fields')">
                    <template x-for="(f, fi) in step.fields" :key="f._id">
                        <div data-sort class="group flex min-w-0 items-start gap-2 rounded-xl border bg-canvas p-2.5 transition"
                            :class="[(f.half && !['choice','multi','textarea'].includes(f.type)) ? '' : 'sm:col-span-2',
                                sel?.step === si && sel?.field === fi ? 'border-brand ring-2 ring-brand/30' : (issuesAt('steps.' + si + '.fields.' + fi).length ? 'border-bad/60' : 'border-line hover:border-ink/30')]"
                            @click.stop="select(si, fi)" @keydown.enter="select(si, fi)" tabindex="0" role="button" :aria-label="tr(f.label) || f.key">
                            <span data-handle class="mt-0.5 cursor-grab touch-none text-muted active:cursor-grabbing" title="{{ __('admin.builder.drag') }}">{!! icon_svg('grip-vertical', 'size-4') !!}</span>
                            <span class="mt-0.5 shrink-0 text-muted">{!! $typeIcon('f.type') !!}</span>
                            <span class="min-w-0 flex-1">
                                <span class="block truncate font-semibold"><span x-text="tr(f.label) || '—'"></span><span x-show="f.required" class="text-brand"> *</span></span>
                                <span class="mt-1 flex flex-wrap gap-1">
                                    <span class="tag font-mono !font-semibold text-muted" x-text="f.key"></span>
                                    <span x-show="f.when" class="tag max-w-full bg-brand/15" :title="whenText(f)">{!! icon_svg('git-branch', 'size-3') !!}<span class="truncate" x-text="whenText(f)"></span></span>
                                    <span x-show="f.departments !== 'all'" class="tag">{!! icon_svg('eye', 'size-3') !!}<span x-text="visMode(f) === 'coordinator' ? @js(__('admin.builder.vis_coordinator_short')) : (Array.isArray(f.departments) ? f.departments.map(k => dept(k).label).join(', ') : '')"></span></span>
                                </span>
                            </span>
                        </div>
                    </template>
                    <p x-show="!step.fields.length" class="rounded-xl border border-dashed border-line p-3 text-center text-sm text-muted sm:col-span-2">{{ __('admin.builder.empty_step') }}</p>
                </div>

                <div class="mt-3 flex flex-wrap gap-1.5" x-data="{ open: false }">
                    <button type="button" class="btn-ghost btn-sm" @click.stop="open = !open" :aria-expanded="open">{!! icon_svg('plus', 'size-4') !!}{{ __('admin.builder.add_field') }}</button>
                    <template x-if="open">
                        <div class="flex flex-wrap gap-1.5">
                            @foreach ($types as $t => $icon)
                                <button type="button" class="chip" @click.stop="addField('{{ $t }}', si); open = false">{!! icon_svg($icon, 'size-4') !!}{{ __('admin.builder.types.'.$t) }}</button>
                            @endforeach
                        </div>
                    </template>
                </div>
            </div>
        </template>

        <button type="button" class="btn w-full border-dashed" @click="addStep()">{!! icon_svg('plus', 'size-4') !!}{{ __('admin.builder.add_step') }}</button>
    </div>

    {{-- Inspector: side panel on wide screens, bottom sheet on phones --}}
    <aside class="lg:sticky lg:top-4">
        <div x-show="field" x-cloak class="fixed inset-0 z-30 bg-black/40 lg:hidden" @click="sel = null" aria-hidden="true"></div>
        <div x-show="!field" class="hidden rounded-2xl border border-dashed border-line p-6 text-sm text-muted lg:block">
            {!! icon_svg('mouse-pointer-click', 'size-6') !!}
            <p class="mt-2">{{ __('admin.builder.inspector_empty') }}</p>
        </div>
        <div x-show="field" x-cloak class="fixed inset-x-0 bottom-0 z-40 max-h-[80vh] overflow-y-auto rounded-t-3xl border border-line bg-surface p-5 shadow-2xl lg:static lg:max-h-[calc(100vh-2rem)] lg:rounded-2xl lg:shadow-none"
            @keydown.escape="sel = null">
            <template x-if="field">
                <div class="space-y-5">
                    <div class="flex items-center justify-between gap-2">
                        <p class="eyebrow">{{ __('admin.builder.field') }}</p>
                        <div class="flex">
                            <button type="button" class="icon-btn" @click="duplicateField()" aria-label="{{ __('admin.builder.duplicate') }}" title="{{ __('admin.builder.duplicate') }}">{!! icon_svg('copy', 'size-4') !!}</button>
                            <button type="button" class="icon-btn hover:!text-bad" @click="removeField()" aria-label="{{ __('admin.builder.remove_field') }}" title="{{ __('admin.builder.remove_field') }}">{!! icon_svg('trash-2', 'size-4') !!}</button>
                            <button type="button" class="icon-btn" @click="sel = null" aria-label="{{ __('ui.close') }}">{!! icon_svg('x', 'size-4') !!}</button>
                        </div>
                    </div>
                    <template x-for="issue in issuesAt('steps.' + sel.step + '.fields.' + sel.field)">
                        <p class="rounded-xl border border-bad/40 bg-bad/10 px-3 py-2 text-sm" x-text="issue.message"></p>
                    </template>

                    @include('admin.builder._tr', ['m' => 'field.label', 'label' => __('admin.builder.label'), 'required' => true, 'input' => 'labelChanged(field)'])
                    @include('admin.builder._tr', ['m' => 'field.hint', 'label' => __('admin.builder.hint')])

                    <div>
                        <span class="label">{{ __('admin.builder.type') }}</span>
                        <div class="grid grid-cols-3 gap-1.5">
                            @foreach ($types as $t => $icon)
                                <button type="button" @click="setType(field, '{{ $t }}')" class="flex min-h-14 flex-col items-center justify-center gap-1 rounded-xl border px-1 text-xs font-bold"
                                    :class="field.type === '{{ $t }}' ? 'border-brand bg-brand/10 text-ink' : 'border-line text-muted hover:text-ink'" :aria-pressed="field.type === '{{ $t }}'">
                                    {!! icon_svg($icon, 'size-4') !!}{{ __('admin.builder.types.'.$t) }}</button>
                            @endforeach
                        </div>
                    </div>

                    <div class="flex flex-wrap gap-x-5 gap-y-2">
                        <label class="flex items-center gap-2 font-semibold"><input type="checkbox" x-model="field.required" class="size-4 accent-[var(--brand)]">{{ __('admin.builder.required') }}</label>
                        <label class="flex items-center gap-2 font-semibold" x-show="!['choice','multi','textarea'].includes(field.type)"><input type="checkbox" x-model="field.half" class="size-4 accent-[var(--brand)]">{{ __('admin.builder.half') }}</label>
                    </div>

                    {{-- Options --}}
                    <div x-show="['choice','multi'].includes(field.type)">
                        <span class="label">{{ __('admin.builder.options') }}</span>
                        <div class="space-y-1.5">
                            <template x-for="(o, oi) in field.options" :key="o._id">
                                <div class="flex items-center gap-1.5">
                                    <input data-option-input x-model="o.label.el" @input="optionChanged(field, o)" class="field min-h-10 min-w-0 flex-1 text-[15px]" placeholder="{{ __('admin.builder.option') }}" :aria-label="@js(__('admin.builder.option')) + ' ' + (oi + 1) + ' (ΕΛ)'">
                                    <input x-model="o.label.en" @input="optionChanged(field, o)" class="field min-h-10 min-w-0 flex-1 text-sm" placeholder="English" :aria-label="@js(__('admin.builder.option')) + ' ' + (oi + 1) + ' (EN)'">
                                    <button type="button" class="icon-btn shrink-0" @click="moveOption(field, oi, -1)" :disabled="oi === 0" aria-label="{{ __('admin.builder.move_up') }}">{!! icon_svg('chevron-up', 'size-4') !!}</button>
                                    <button type="button" class="icon-btn shrink-0 hover:!text-bad" @click="field.options.splice(oi, 1)" aria-label="{{ __('admin.builder.remove') }}">{!! icon_svg('x', 'size-4') !!}</button>
                                </div>
                            </template>
                        </div>
                        <button type="button" class="btn-ghost btn-sm mt-1" @click="addOption(field)">{!! icon_svg('plus', 'size-4') !!}{{ __('admin.builder.add_option') }}</button>
                    </div>

                    {{-- Condition --}}
                    <div class="rounded-xl bg-soft p-3">
                        <label class="flex items-center gap-2 font-semibold">
                            <input type="checkbox" :checked="!!field.when" @change="toggleCondition(field, $event.target.checked)" :disabled="!field.when && !conditionSources().length" class="size-4 accent-[var(--brand)]">
                            {!! icon_svg('git-branch', 'size-4') !!}{{ __('admin.builder.condition') }}
                        </label>
                        <p x-show="!field.when && !conditionSources().length" class="hint">{{ __('admin.builder.condition_none') }}</p>
                        <template x-if="field.when">
                            <div class="mt-2 space-y-2">
                                <div class="flex flex-wrap items-center gap-2 text-sm">
                                    <span>{{ __('admin.builder.when_show') }}</span>
                                    <select class="field min-h-10 w-auto max-w-full flex-1 text-sm" :value="field.when.field" @change="field.when = { field: $event.target.value, in: [], not: null }" aria-label="{{ __('admin.builder.when_field') }}">
                                        <template x-for="src in conditionSources()" :key="src._id"><option :value="src.key" x-text="tr(src.label) || src.key" :selected="src.key === field.when.field"></option></template>
                                    </select>
                                    <select class="field min-h-10 w-auto text-sm" :value="whenOp(field)" @change="setWhenOp(field, $event.target.value)" aria-label="{{ __('admin.builder.when_op') }}">
                                        <option value="in" :selected="whenOp(field) === 'in'">{{ __('admin.builder.when_in') }}</option>
                                        <option value="not" :selected="whenOp(field) === 'not'">{{ __('admin.builder.when_not') }}</option>
                                    </select>
                                </div>
                                <div class="flex flex-wrap gap-1.5">
                                    <template x-for="o in (fieldByKey(field.when.field)?.options || [])" :key="o._id">
                                        <button type="button" :class="whenValues(field).includes(o.value) ? 'chip-on' : 'chip'" @click="toggleWhenValue(field, o.value)" :aria-pressed="whenValues(field).includes(o.value)" x-text="tr(o.label) || o.value"></button>
                                    </template>
                                </div>
                            </div>
                        </template>
                    </div>

                    {{-- Visibility --}}
                    <div class="rounded-xl bg-soft p-3">
                        <span class="label">{!! icon_svg('eye', 'size-4 inline -mt-0.5') !!} {{ __('admin.builder.visibility') }}</span>
                        <div class="space-y-1.5 text-[15px]">
                            @foreach (['all', 'some', 'coordinator'] as $mode)
                                <label class="flex items-start gap-2"><input type="radio" :name="'vis-' + field._id" :checked="visMode(field) === '{{ $mode }}'" @change="setVisMode(field, '{{ $mode }}')" class="mt-1 size-4 accent-[var(--brand)]">
                                    <span>{{ __('admin.builder.vis_'.$mode) }}</span></label>
                            @endforeach
                        </div>
                        <div x-show="visMode(field) === 'some'" class="mt-2 flex flex-wrap gap-1.5">
                            <template x-for="dep in d.departments" :key="dep.key">
                                <button type="button" :class="sees(field, dep.key) ? 'chip-on' : 'chip'" @click="toggleVis(field, dep.key)" :aria-pressed="sees(field, dep.key)" x-text="dept(dep.key).label"></button>
                            </template>
                            <p x-show="!d.departments.length" class="hint">{{ __('admin.builder.matrix_no_departments') }}</p>
                        </div>
                    </div>

                    <div>
                        <label class="label" :for="'key-' + field._id">{{ __('admin.builder.key') }}<span class="hint">{{ __('admin.builder.key_hint') }}</span></label>
                        <input :id="'key-' + field._id" x-model="field.key" @input="field._keyTouched = true" class="field font-mono text-sm" maxlength="40" spellcheck="false" autocapitalize="off">
                    </div>
                </div>
            </template>
        </div>
    </aside>
</section>
