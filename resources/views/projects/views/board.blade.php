@php($editable = $canEdit && ! $project->isArchived())
@php($byStatus = $tasks->groupBy('status_id'))
<div class="-mx-4 overflow-x-auto px-4 pb-4 sm:-mx-6 sm:px-6" x-data="board(@js(['moveUrl' => url('/tasks/__ID__/move'), 'editable' => $editable]))">
    <div class="flex items-start gap-3">
        @foreach ($statuses as $status)
            @php($cards = $byStatus->get($status->id, collect()))
            <section class="flex w-[290px] shrink-0 flex-col rounded-2xl bg-soft p-2.5" aria-label="{{ $status->label() }}">
                <header class="flex items-center gap-2 px-1.5 pt-1 pb-2">
                    <span class="size-2.5 rounded-full" style="background: {{ $status->color }}"></span>
                    <h3 class="flex-1 truncate text-[15px]">{{ $status->label() }}</h3>
                    <span class="text-sm font-bold text-muted tabular-nums" data-count>{{ $cards->count() }}</span>
                    @if ($canManage)
                        <div class="relative" x-data="{ open: false }" @click.outside="open = false">
                            <button type="button" class="icon-btn size-7" @click="open = !open" aria-label="{{ __('ui.statuses.manage') }}">{!! icon_svg('ellipsis', 'size-4') !!}</button>
                            <div x-show="open" x-cloak class="absolute end-0 z-20 mt-1 w-64 rounded-xl border border-line bg-surface p-3 shadow-xl">
                                <form method="POST" action="{{ route('projects.statuses.update', [$project, $status]) }}" class="space-y-2">
                                    @csrf @method('PUT')
                                    <input class="field min-h-9 text-sm" name="name" value="{{ $status->label() }}" required maxlength="40" aria-label="{{ __('ui.statuses.name') }}">
                                    <div class="flex gap-2">
                                        <select name="category" class="field min-h-9 text-sm" aria-label="{{ __('ui.statuses.category') }}">
                                            @foreach (\App\Models\TaskStatus::CATEGORIES as $c)<option value="{{ $c }}" @selected($status->category === $c)>{{ __('ui.statuses.categories.'.$c) }}</option>@endforeach
                                        </select>
                                        <input type="color" name="color" value="{{ $status->color }}" class="h-9 w-11 shrink-0 cursor-pointer rounded-lg border border-line bg-surface" aria-label="{{ __('ui.statuses.color') }}">
                                    </div>
                                    <button class="btn-dark btn-sm w-full">{{ __('ui.save') }}</button>
                                </form>
                                <div class="mt-2 flex gap-1">
                                    @foreach (['left' => 'arrow-left', 'right' => 'arrow-right'] as $dir => $icon)
                                        <form method="POST" action="{{ route('projects.statuses.move', [$project, $status]) }}">@csrf<input type="hidden" name="dir" value="{{ $dir }}"><button class="icon-btn" aria-label="{{ __('ui.statuses.move_'.$dir) }}">{!! icon_svg($icon, 'size-4') !!}</button></form>
                                    @endforeach
                                    <form method="POST" action="{{ route('projects.statuses.destroy', [$project, $status]) }}" class="ms-auto" onsubmit="return confirm(@js(__('ui.statuses.confirm_delete')))">
                                        @csrf @method('DELETE')
                                        <button class="icon-btn hover:!text-bad" aria-label="{{ __('ui.delete') }}">{!! icon_svg('trash-2', 'size-4') !!}</button>
                                    </form>
                                </div>
                            </div>
                        </div>
                    @endif
                </header>
                <div class="flex min-h-16 flex-col gap-2" data-status="{{ $status->id }}" x-init="column($el)">
                    @foreach ($cards as $task)
                        @php($late = $task->isOverdue())
                        <a href="{{ route('tasks.show', $task) }}" data-id="{{ $task->id }}" class="block cursor-grab rounded-xl border border-line bg-surface p-3 shadow-[0_1px_0_rgba(0,0,0,.04)] hover:border-brand active:cursor-grabbing">
                            <div class="flex items-start justify-between gap-2">
                                <span class="text-[13px] text-muted tabular-nums">{{ $project->key }}-{{ $task->number }}</span>
                                @include('partials.priority', ['priority' => $task->priority, 'compact' => true])
                            </div>
                            <div class="mt-1 font-semibold leading-snug">{{ $task->title }}</div>
                            <div class="mt-2 flex flex-wrap items-center gap-x-3 gap-y-1 text-[13px] text-muted">
                                @if ($task->department)<span class="tag !text-[11px]" style="background: {{ $task->department->color }}; color: {{ $task->department->textColor() }}">{{ $task->department->label() }}</span>@endif
                                @if ($task->subtasks_count)<span>{!! icon_svg('list-tree', 'inline size-3.5 align-[-2px]') !!} {{ $task->subtasks_count }}</span>@endif
                                @if ($task->checklist_count)<span>{!! icon_svg('list-checks', 'inline size-3.5 align-[-2px]') !!} {{ $task->checklist_done_count }}/{{ $task->checklist_count }}</span>@endif
                                @if ($task->comments_count)<span>{!! icon_svg('message-square', 'inline size-3.5 align-[-2px]') !!} {{ $task->comments_count }}</span>@endif
                                <span class="ms-auto flex items-center gap-2">
                                    @if ($task->due_date)<span @class(['tabular-nums', 'late' => $late])>{{ local_date($task->due_date, 'd/m') }}</span>@endif
                                    @if ($task->assignee)<span class="avatar !size-6 !text-[10px]" title="{{ $task->assignee->name }}">{{ $task->assignee->initials() }}</span>@endif
                                </span>
                            </div>
                        </a>
                    @endforeach
                </div>
                @if ($editable)
                    <div class="mt-2" x-data="{ adding: false }">
                        <button type="button" x-show="!adding" @click="adding = true; $nextTick(() => $refs.t.focus())" class="flex w-full items-center gap-1.5 rounded-lg px-2 py-1.5 text-sm font-semibold text-muted hover:bg-surface hover:text-ink">{!! icon_svg('plus', 'size-4') !!}{{ __('ui.task.add_card') }}</button>
                        <form x-show="adding" x-cloak method="POST" action="{{ route('tasks.store', $project) }}" @keydown.escape="adding = false">
                            @csrf
                            <input type="hidden" name="status_id" value="{{ $status->id }}">
                            <textarea x-ref="t" name="title" required maxlength="255" rows="2" class="field py-2 text-[15px]" placeholder="{{ __('ui.task.quick_add') }}" @keydown.enter.prevent="$el.form.requestSubmit()"></textarea>
                            <div class="mt-2 flex gap-2"><button class="btn-primary btn-sm">{{ __('ui.add') }}</button><button type="button" class="btn-ghost btn-sm" @click="adding = false">{{ __('ui.cancel') }}</button></div>
                        </form>
                    </div>
                @endif
            </section>
        @endforeach

        @if ($canManage)
            <section class="w-[260px] shrink-0 rounded-2xl border border-dashed border-line p-3">
                <h3 class="text-[15px]">{{ __('ui.statuses.add') }}</h3>
                <form method="POST" action="{{ route('projects.statuses.store', $project) }}" class="mt-2 space-y-2">
                    @csrf
                    <input class="field min-h-9 text-sm" name="name" required maxlength="40" placeholder="{{ __('ui.statuses.name') }}" aria-label="{{ __('ui.statuses.name') }}">
                    <div class="flex gap-2">
                        <select name="category" class="field min-h-9 text-sm" aria-label="{{ __('ui.statuses.category') }}">
                            @foreach (\App\Models\TaskStatus::CATEGORIES as $c)<option value="{{ $c }}" @selected($c === 'doing')>{{ __('ui.statuses.categories.'.$c) }}</option>@endforeach
                        </select>
                        <input type="color" name="color" value="#0891B2" class="h-9 w-11 shrink-0 cursor-pointer rounded-lg border border-line bg-surface" aria-label="{{ __('ui.statuses.color') }}">
                    </div>
                    <button class="btn btn-sm w-full">{!! icon_svg('plus', 'size-4') !!}{{ __('ui.add') }}</button>
                </form>
                <p class="mt-2 text-xs text-muted">{{ __('ui.statuses.hint') }}</p>
            </section>
        @endif
    </div>
</div>
