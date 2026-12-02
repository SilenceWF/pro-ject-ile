{{-- Builder → Departments: who can join a request team, and the tasks each gets. --}}
<section x-show="tab === 'departments'" x-cloak class="mt-5 space-y-4">
    <p class="max-w-3xl text-sm text-muted">{{ __('admin.builder.departments_lead') }}</p>
    <template x-for="issue in issuesAt('departments')"><p class="rounded-xl border border-bad/40 bg-bad/10 px-3 py-2 text-sm" x-text="issue.message"></p></template>
    <div class="flex flex-wrap gap-1.5">
        <template x-for="dep in departments" :key="dep.key">
            <button type="button" :class="inProcess(dep.key) ? 'chip-on' : 'chip'" @click="toggleDept(dep.key)" :aria-pressed="inProcess(dep.key)">
                <span class="size-2.5 rounded-full" :style="'background:' + dep.color"></span><span x-text="dep.label"></span></button>
        </template>
    </div>
    <div class="grid gap-4 lg:grid-cols-2">
        <template x-for="dep in d.departments" :key="dep.key">
            <div class="card !p-4 sm:!p-5">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <h3 class="flex items-center gap-2 text-lg"><span class="size-3 rounded-full" :style="'background:' + dept(dep.key).color"></span><span x-text="dept(dep.key).label"></span></h3>
                    <label class="flex items-center gap-1.5 text-sm font-semibold"><input type="checkbox" x-model="dep.default" class="size-4 accent-[var(--brand)]">{{ __('admin.processes.preselected') }}</label>
                </div>
                <p class="mt-3 label !mb-1">{{ __('admin.builder.tasks') }}</p>
                <div class="space-y-1.5" x-init="sortable($el, () => dep.tasks)">
                    <template x-for="(t, ti) in dep.tasks" :key="t._id">
                        <div data-sort class="flex items-center gap-1.5">
                            <span data-handle class="cursor-grab touch-none text-muted" title="{{ __('admin.builder.drag') }}">{!! icon_svg('grip-vertical', 'size-4') !!}</span>
                            <input x-model="t.el" class="field min-h-10 min-w-0 flex-1 text-[15px]" placeholder="{{ __('admin.builder.task') }}" aria-label="{{ __('admin.builder.task') }} (ΕΛ)">
                            <input x-model="t.en" class="field min-h-10 min-w-0 flex-1 text-sm" placeholder="English" aria-label="{{ __('admin.builder.task') }} (EN)">
                            <button type="button" class="icon-btn shrink-0 hover:!text-bad" @click="dep.tasks.splice(ti, 1)" aria-label="{{ __('admin.builder.remove') }}">{!! icon_svg('x', 'size-4') !!}</button>
                        </div>
                    </template>
                </div>
                <button type="button" class="btn-ghost btn-sm mt-1" @click="addTask(dep)">{!! icon_svg('plus', 'size-4') !!}{{ __('admin.builder.add_task') }}</button>
            </div>
        </template>
    </div>
</section>
