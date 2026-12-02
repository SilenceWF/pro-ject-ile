{{-- Builder → Decisions and the design record. --}}
<section x-show="tab === 'decisions'" x-cloak class="mt-5 grid items-start gap-5 lg:grid-cols-2">
    <div class="card space-y-3">
        <h2 class="text-xl">{{ __('admin.builder.decisions') }}</h2>
        <p class="text-sm text-muted">{{ __('admin.builder.decisions_lead') }}</p>
        <template x-for="issue in issuesAt('decisions')"><p class="rounded-xl border border-bad/40 bg-bad/10 px-3 py-2 text-sm" x-text="issue.message"></p></template>
        <template x-for="(x, xi) in d.decisions" :key="x._id">
            <div class="rounded-xl border border-line p-3">
                <div class="flex items-center gap-1.5">
                    <input x-model="x.label.el" @input="decisionChanged(x)" class="field min-h-10 min-w-0 flex-1 text-[15px] font-semibold" placeholder="{{ __('admin.builder.decision') }}" aria-label="{{ __('admin.builder.decision') }} (ΕΛ)">
                    <input x-model="x.label.en" @input="decisionChanged(x)" class="field min-h-10 min-w-0 flex-1 text-sm" placeholder="English" aria-label="{{ __('admin.builder.decision') }} (EN)">
                    <button type="button" class="icon-btn shrink-0 hover:!text-bad" @click="d.decisions.splice(xi, 1)" aria-label="{{ __('admin.builder.remove') }}">{!! icon_svg('x', 'size-4') !!}</button>
                </div>
                <div class="mt-2 flex flex-wrap items-center justify-between gap-2 text-sm">
                    <label class="flex items-center gap-2"><input type="checkbox" x-model="x.rejects" :disabled="x.key === 'rejected'" class="size-4 accent-[var(--brand)]">{{ __('admin.builder.rejects') }}</label>
                    <span class="font-mono text-muted" x-text="x.key"></span>
                </div>
            </div>
        </template>
        <button type="button" class="btn-ghost btn-sm" @click="addDecision()">{!! icon_svg('plus', 'size-4') !!}{{ __('admin.builder.add_decision') }}</button>
    </div>

    <div class="card space-y-4">
        <h2 class="text-xl">{{ __('admin.builder.record') }}</h2>
        <p class="text-sm text-muted">{{ __('admin.builder.record_lead') }}</p>
        @include('admin.builder._tr', ['m' => 'd.record.title', 'label' => __('admin.builder.record_title')])
        <div>
            <span class="label">{{ __('admin.builder.signatures') }}</span>
            <div class="space-y-1.5" x-init="sortable($el, () => d.record.signatures)">
                <template x-for="(s, i) in d.record.signatures" :key="s._id">
                    <div data-sort class="flex items-center gap-1.5">
                        <span data-handle class="cursor-grab touch-none text-muted" title="{{ __('admin.builder.drag') }}">{!! icon_svg('grip-vertical', 'size-4') !!}</span>
                        <input x-model="s.el" class="field min-h-10 min-w-0 flex-1 text-[15px]" placeholder="{{ __('admin.builder.signature') }}" aria-label="{{ __('admin.builder.signature') }} (ΕΛ)">
                        <input x-model="s.en" class="field min-h-10 min-w-0 flex-1 text-sm" placeholder="English" aria-label="{{ __('admin.builder.signature') }} (EN)">
                        <button type="button" class="icon-btn shrink-0 hover:!text-bad" @click="d.record.signatures.splice(i, 1)" aria-label="{{ __('admin.builder.remove') }}">{!! icon_svg('x', 'size-4') !!}</button>
                    </div>
                </template>
            </div>
            <button type="button" class="btn-ghost btn-sm mt-1" @click="addSignature()">{!! icon_svg('plus', 'size-4') !!}{{ __('admin.builder.add_signature') }}</button>
        </div>
    </div>
</section>
