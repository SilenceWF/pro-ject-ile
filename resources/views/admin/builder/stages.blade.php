{{-- Builder → Stages: the flow as a diagram (drag boxes, draw arrows) and the stage inspector. --}}
@php
    $flowLabels = [
        'end' => __('ui.flow.terminal.end'), 'close' => __('ui.flow.terminal.close'), 'connect' => __('admin.flow.connect'),
        'when' => __('admin.flow.when'), 'join' => __('admin.flow.join'), 'gateDecision' => __('admin.flow.gate_decision'), 'gateTasks' => __('admin.flow.gate_tasks'),
    ];
@endphp
<section x-show="tab === 'stages'" x-cloak class="mt-5 space-y-4">
    <div class="flex flex-wrap items-center justify-between gap-2">
        <p class="max-w-3xl text-sm text-muted">{{ __('admin.flow.lead') }}</p>
        <button type="button" class="btn btn-sm" @click="addStage()">{!! icon_svg('plus', 'size-4') !!}{{ __('admin.builder.add_stage') }}</button>
    </div>
    <template x-for="issue in issuesAt('stages').filter(i => i.path === 'stages')"><p class="rounded-xl border border-bad/40 bg-bad/10 px-3 py-2 text-sm" x-text="issue.message"></p></template>

    <div class="grid items-start gap-5 xl:grid-cols-[minmax(0,1fr)_360px]">
        {{-- Diagram --}}
        <div class="card overflow-hidden !p-0 xl:sticky xl:top-4"
            x-data="flowDiagram({ editable: true, source() { return flowSource() }, labels: @js($flowLabels), onChange: (c) => flowChange(c), onSelect: (s) => flowSelect(s) })"
            >
            <div class="flex flex-wrap items-center gap-1 border-b border-line px-3 py-2 text-sm">
                <button type="button" class="icon-btn" @click="setZoom(zoom - 0.1)" aria-label="{{ __('admin.flow.zoom_out') }}">{!! icon_svg('zoom-out', 'size-4') !!}</button>
                <span class="w-12 text-center tabular-nums" x-text="Math.round(zoom * 100) + '%'"></span>
                <button type="button" class="icon-btn" @click="setZoom(zoom + 0.1)" aria-label="{{ __('admin.flow.zoom_in') }}">{!! icon_svg('zoom-in', 'size-4') !!}</button>
                <button type="button" class="btn-ghost btn-sm" @click="relayout()">{!! icon_svg('layout-grid', 'size-4') !!}{{ __('admin.flow.auto_layout') }}</button>
                <span class="ms-auto hidden text-[13px] text-muted md:inline">{{ __('admin.flow.hint') }}</span>
            </div>
            <div class="max-h-[70vh] overflow-auto bg-canvas [background-image:radial-gradient(var(--line)_1px,transparent_1px)] [background-size:20px_20px]">
                <div x-ref="canvas" class="relative"></div>
            </div>
            <div class="flex flex-wrap gap-x-4 gap-y-1 border-t border-line px-3 py-2 text-[12px] text-muted">
                <span>⤳ {{ __('admin.flow.when') }}</span><span>⫴ {{ __('admin.flow.join') }}</span><span>◆ {{ __('admin.flow.gate_decision') }}</span><span>🔒 {{ __('admin.flow.gate_tasks') }}</span>
                <span><span class="inline-block w-6 border-t-2 border-dashed border-muted align-middle"></span> {{ __('admin.flow.legend_skip') }}</span>
            </div>
        </div>

        {{-- Inspector --}}
        <aside class="space-y-4">
            <div x-show="!stage && !sel?.edge" class="rounded-2xl border border-dashed border-line p-5 text-sm text-muted">{{ __('admin.flow.inspector_empty') }}</div>

            {{-- An arrow --}}
            <template x-if="sel?.edge">
                <div class="card space-y-3">
                    <p class="eyebrow">{{ __('admin.flow.arrow') }}</p>
                    <p class="font-semibold"><span x-text="targets('').find(t => t.key === sel.edge.from)?.label ?? sel.edge.from"></span> → <span x-text="targets('').find(t => t.key === sel.edge.to)?.label ?? sel.edge.to"></span></p>
                    <p x-show="sel.edge.kind === 'route'" class="text-sm">{{ __('admin.flow.route_of') }} <b x-text="tr(d.decisions.find(x => x.key === sel.edge.decision)?.label) || sel.edge.decision"></b></p>
                    <p x-show="sel.edge.kind === 'implicit'" class="hint">{{ __('admin.flow.implicit') }}</p>
                    <div x-show="sel.edge.kind !== 'route' && d.decisions.length">
                        <label class="label" for="edge-route">{{ __('admin.flow.make_route') }}</label>
                        <select id="edge-route" class="field min-h-10 text-sm" @change="edgeToRoute(sel.edge, $event.target.value)">
                            <option value="">—</option>
                            <template x-for="x in d.decisions" :key="x._id"><option :value="x.key" x-text="tr(x.label) || x.key"></option></template>
                        </select>
                    </div>
                    <button type="button" class="btn-danger btn-sm" @click="removeEdge(sel.edge)">{!! icon_svg('trash-2', 'size-4') !!}{{ __('admin.flow.remove_arrow') }}</button>
                </div>
            </template>

            {{-- A stage --}}
            <template x-if="stage">
                <div class="card space-y-5">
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

                    {{-- What follows --}}
                    <div class="rounded-xl bg-soft p-3">
                        <span class="label">{{ __('admin.flow.next') }}<span class="hint">{{ __('admin.flow.next_hint') }}</span></span>
                        <div class="flex flex-wrap gap-1.5">
                            <template x-for="t in targets(stage.key)" :key="t.key">
                                <button type="button" :class="nextOf(sel.stage).includes(t.key) ? 'chip-on' : 'chip'" @click="toggleNext(sel.stage, t.key)" :aria-pressed="nextOf(sel.stage).includes(t.key)" x-text="t.label"></button>
                            </template>
                        </div>
                        <button type="button" x-show="stage.next" class="btn-ghost btn-sm mt-1" @click="resetNext(sel.stage)">{{ __('admin.flow.reset_next') }}</button>
                        <label class="mt-3 flex items-start gap-2 text-[15px]"><input type="checkbox" class="mt-1 size-4 accent-[var(--brand)]" :checked="!!stage.join" @change="$event.target.checked ? stage.join = true : delete stage.join">
                            <span>⫴ {{ __('admin.flow.join') }}<span class="hint">{{ __('admin.flow.join_hint') }}</span></span></label>
                    </div>

                    {{-- Skip by answers --}}
                    <div class="rounded-xl bg-soft p-3" x-show="sel.stage > 0">
                        <label class="flex items-start gap-2 font-semibold"><input type="checkbox" class="mt-1 size-4 accent-[var(--brand)]" :checked="!!stage.when" @change="toggleStageWhen(stage, $event.target.checked)" :disabled="!stage.when && !choiceFields().length">
                            <span>⤳ {{ __('admin.flow.when') }}<span class="hint font-normal">{{ __('admin.flow.when_hint') }}</span></span></label>
                        <template x-if="stage.when">
                            <div class="mt-2 space-y-2">
                                <div class="flex flex-wrap items-center gap-2 text-sm">
                                    <select class="field min-h-10 w-auto max-w-full flex-1 text-sm" :value="stage.when.field" @change="stage.when = { field: $event.target.value, in: [], not: null }" aria-label="{{ __('admin.builder.when_field') }}">
                                        <template x-for="src in choiceFields()" :key="src._id"><option :value="src.key" x-text="tr(src.label) || src.key" :selected="src.key === stage.when.field"></option></template>
                                    </select>
                                    <select class="field min-h-10 w-auto text-sm" :value="whenOp(stage)" @change="setWhenOp(stage, $event.target.value)" aria-label="{{ __('admin.builder.when_op') }}">
                                        <option value="in" :selected="whenOp(stage) === 'in'">{{ __('admin.builder.when_in') }}</option>
                                        <option value="not" :selected="whenOp(stage) === 'not'">{{ __('admin.builder.when_not') }}</option>
                                    </select>
                                </div>
                                <div class="flex flex-wrap gap-1.5">
                                    <template x-for="o in (fieldByKey(stage.when.field)?.options || [])" :key="o._id">
                                        <button type="button" :class="whenValues(stage).includes(o.value) ? 'chip-on' : 'chip'" @click="toggleWhenValue(stage, o.value)" x-text="tr(o.label) || o.value"></button>
                                    </template>
                                </div>
                            </div>
                        </template>
                        <p x-show="!stage.when && !choiceFields().length" class="hint">{{ __('admin.builder.condition_none') }}</p>
                    </div>

                    {{-- Gates --}}
                    <div class="rounded-xl bg-soft p-3">
                        <span class="label">{{ __('admin.flow.gates') }}<span class="hint">{{ __('admin.flow.gates_hint') }}</span></span>
                        <label class="flex items-center gap-2 text-[15px]"><input type="checkbox" class="size-4 accent-[var(--brand)]" :checked="!!stage.requires?.decision" @change="toggleGate(stage, 'decision')">◆ {{ __('admin.flow.gate_decision') }}</label>
                        <p class="mt-2 text-sm">🔒 {{ __('admin.flow.gate_tasks') }}</p>
                        <div class="mt-1 flex flex-wrap gap-1.5">
                            <template x-for="dep in d.departments" :key="dep.key">
                                <button type="button" :class="(stage.requires?.tasks_done || []).includes(dep.key) ? 'chip-on' : 'chip'" @click="toggleGate(stage, 'tasks', dep.key)" x-text="dept(dep.key).label"></button>
                            </template>
                        </div>
                    </div>

                    {{-- Routes by decision --}}
                    <div class="rounded-xl bg-soft p-3">
                        <span class="label">{{ __('admin.flow.routes') }}<span class="hint">{{ __('admin.flow.routes_hint') }}</span></span>
                        <div class="space-y-1.5">
                            <template x-for="x in d.decisions" :key="x._id">
                                <div class="flex items-center gap-2 text-sm">
                                    <span class="w-36 shrink-0 truncate font-semibold" x-text="tr(x.label) || x.key"></span>
                                    <select class="field min-h-9 text-sm" :value="stage.routes?.[x.key] || ''" @change="setRoute(stage, x.key, $event.target.value)" :aria-label="tr(x.label)">
                                        <option value="">{{ __('admin.flow.no_route') }}</option>
                                        <template x-for="t in targets(stage.key)" :key="t.key"><option :value="t.key" x-text="t.label" :selected="stage.routes?.[x.key] === t.key"></option></template>
                                    </select>
                                </div>
                            </template>
                        </div>
                    </div>
                    <p class="text-sm text-muted">{{ __('admin.builder.key') }}: <span class="font-mono" x-text="stage.key"></span></p>
                </div>
            </template>
        </aside>
    </div>
</section>
