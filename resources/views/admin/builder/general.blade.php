{{-- Builder → General: name, numbering, colour, due date, title field. --}}
<section x-show="tab === 'general'" x-cloak class="mt-5 grid items-start gap-5 lg:grid-cols-2">
    <div class="card space-y-5">
        <template x-for="issue in issues.filter(i => ['key','name','numbering','title_field','color'].includes(i.path))"><p class="rounded-xl border border-bad/40 bg-bad/10 px-3 py-2 text-sm" x-text="issue.message"></p></template>
        @include('admin.builder._tr', ['m' => 'd.name', 'label' => __('admin.builder.name'), 'required' => true])
        @include('admin.builder._tr', ['m' => 'd.description', 'label' => __('admin.builder.description'), 'area' => true])
        <div>
            <span class="label">{{ __('admin.builder.key') }}</span>
            <p class="font-mono">{{ $process->key }}</p>
            <p class="hint">{{ __('admin.builder.process_key_hint') }}</p>
        </div>
    </div>
    <div class="card space-y-5">
        <div>
            <label class="label" for="b-numbering">{{ __('admin.processes.numbering') }}<span class="hint">{{ __('admin.builder.numbering_hint') }}</span></label>
            <input id="b-numbering" x-model="d.numbering" @input="d.numbering = d.numbering.toUpperCase()" class="field font-mono" maxlength="30" spellcheck="false">
            <p class="hint">{{ __('admin.builder.example') }}: <b class="font-mono text-ink" x-text="numberExample"></b></p>
        </div>
        <div>
            <label class="label" for="b-title">{{ __('admin.builder.title_field') }}<span class="hint">{{ __('admin.builder.title_field_hint') }}</span></label>
            <select id="b-title" x-model="d.title_field" class="field">
                <template x-for="x in allFields" :key="x.f._id"><option :value="x.f.key" x-text="(tr(x.f.label) || x.f.key)" :selected="x.f.key === d.title_field"></option></template>
            </select>
        </div>
        <div class="grid gap-4 sm:grid-cols-2">
            <div>
                <label class="label" for="b-color">{{ __('admin.builder.color') }}</label>
                <div class="flex items-center gap-2">
                    <input type="color" :value="d.color" @input="d.color = $event.target.value.toUpperCase()" class="h-11 w-14 cursor-pointer rounded-xl border border-line bg-surface p-1" aria-label="{{ __('admin.builder.color') }}">
                    <input id="b-color" x-model="d.color" class="field font-mono" maxlength="7">
                </div>
            </div>
            <div>
                <label class="label" for="b-due">{{ __('admin.builder.due_days') }}</label>
                <input id="b-due" type="number" min="1" max="365" x-model.number="d.due_days" class="field">
            </div>
        </div>
        <label class="flex items-center gap-2 font-semibold"><input type="checkbox" x-model="d.attachments" class="size-4 accent-[var(--brand)]">{{ __('admin.builder.attachments') }}</label>
    </div>
</section>
