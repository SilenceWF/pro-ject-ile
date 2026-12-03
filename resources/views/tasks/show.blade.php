@extends('layouts.app', ['title' => $task->code().' '.$task->title])

@section('content')
@php($ro = ! $canUpdate)
@php($roOwner = ! $canEdit || $project->isArchived())
<div class="flex flex-wrap items-center gap-2 text-sm font-bold text-muted">
    <a href="{{ route('projects.show', $project) }}" class="hover:text-ink">{{ $project->title }}</a>
    @if ($task->parent)<span>/</span><a href="{{ route('tasks.show', $task->parent) }}" class="hover:text-ink">{{ $task->parent->code() }}</a>@endif
    <span>/</span><span class="tabular-nums">{{ $task->code() }}</span>
</div>

<div class="mt-3 grid gap-6 lg:grid-cols-[minmax(0,1fr)_340px]">
    <div class="min-w-0 space-y-6">
        {{-- Title and description --}}
        <form method="POST" action="{{ route('tasks.update', $task) }}" class="card" x-data="{ editing: false }">
            @csrf @method('PATCH')
            <div class="flex items-start gap-3">
                <span class="mt-2.5 size-3 shrink-0 rounded-full" style="background: {{ $task->status->color }}"></span>
                <div class="min-w-0 flex-1">
                    <h1 x-show="!editing" @class(['text-2xl sm:text-3xl', 'line-through opacity-70' => $task->isDone()])>{{ $task->title }}</h1>
                    @unless ($roOwner)
                        <input x-show="editing" x-cloak name="title" value="{{ $task->title }}" class="field text-xl font-extrabold" required maxlength="255" aria-label="{{ __('ui.task.fields.title') }}">
                    @endunless
                    <div class="mt-1 flex flex-wrap gap-x-3 text-sm text-muted">
                        <span>{{ __('ui.task.created_by', ['name' => $task->creator?->name ?? '—', 'date' => local_dt($task->created_at)]) }}</span>
                        @if ($task->completed_at)<span class="text-ok">{{ __('ui.task.completed_at', ['date' => local_dt($task->completed_at)]) }}</span>@endif
                    </div>
                </div>
                @unless ($ro)
                    <button type="button" class="icon-btn" x-show="!editing" @click="editing = true" aria-label="{{ __('ui.edit') }}">{!! icon_svg('pencil', 'size-4') !!}</button>
                @endunless
            </div>
            <div class="mt-4">
                <div x-show="!editing" class="prose-app {{ $task->description ? '' : 'text-muted' }}">{{ $task->description ?: __('ui.task.no_description') }}</div>
                @unless ($ro)
                    <textarea x-show="editing" x-cloak name="description" rows="6" class="field min-h-32 py-2.5" placeholder="{{ __('ui.task.description_placeholder') }}" aria-label="{{ __('ui.task.fields.description') }}">{{ $task->description }}</textarea>
                    <div x-show="editing" x-cloak class="mt-3 flex gap-2"><button class="btn-primary btn-sm">{{ __('ui.save') }}</button><button type="button" class="btn-ghost btn-sm" @click="editing = false">{{ __('ui.cancel') }}</button></div>
                @endunless
            </div>
        </form>

        {{-- Subtasks --}}
        @if (! $task->parent_id)
            <section class="card">
                <h2 class="flex items-center gap-2 text-lg">{!! icon_svg('list-tree', 'size-5') !!}{{ __('ui.task.subtasks') }} <span class="text-muted">· {{ $task->subtasks->count() }}</span></h2>
                <div class="mt-2">
                    @foreach ($task->subtasks as $sub)
                        @php($sub->setRelation('project', $project))
                        @include('partials.task-row', ['task' => $sub])
                    @endforeach
                </div>
                @unless ($roOwner)
                    <form method="POST" action="{{ route('tasks.store', $project) }}" class="mt-3 flex gap-2">
                        @csrf
                        <input type="hidden" name="parent_id" value="{{ $task->id }}">
                        <input name="title" class="field min-h-10 text-[15px]" required maxlength="255" placeholder="{{ __('ui.task.add_subtask') }}" aria-label="{{ __('ui.task.add_subtask') }}">
                        <button class="btn btn-sm shrink-0">{!! icon_svg('plus', 'size-4') !!}{{ __('ui.add') }}</button>
                    </form>
                @endunless
            </section>
        @endif

        {{-- Checklist --}}
        <section class="card">
            @php($done = $task->checklist->where('is_done', true)->count())
            <h2 class="flex items-center gap-2 text-lg">{!! icon_svg('list-checks', 'size-5') !!}{{ __('ui.task.checklist') }} @if ($task->checklist->count())<span class="text-muted">· {{ $done }}/{{ $task->checklist->count() }}</span>@endif</h2>
            <ul class="mt-2 space-y-1">
                @foreach ($task->checklist as $item)
                    <li class="group flex items-center gap-3 rounded-lg px-1 py-1 hover:bg-soft">
                        <form method="POST" action="{{ route('tasks.checklist.toggle', [$task, $item]) }}">
                            @csrf @method('PATCH')
                            <button @disabled($ro) class="flex size-5 items-center justify-center rounded border-2 {{ $item->is_done ? 'border-ok bg-ok text-white' : 'border-line' }}" aria-label="{{ $item->title }}" aria-pressed="{{ $item->is_done ? 'true' : 'false' }}">@if ($item->is_done){!! icon_svg('check', 'size-3.5') !!}@endif</button>
                        </form>
                        <span @class(['flex-1', 'text-muted line-through' => $item->is_done])>{{ $item->title }}</span>
                        @unless ($ro)
                            <form method="POST" action="{{ route('tasks.checklist.destroy', [$task, $item]) }}" class="opacity-0 group-hover:opacity-100 focus-within:opacity-100">
                                @csrf @method('DELETE')
                                <button class="icon-btn size-7" aria-label="{{ __('ui.delete') }}">{!! icon_svg('x', 'size-4') !!}</button>
                            </form>
                        @endunless
                    </li>
                @endforeach
            </ul>
            @unless ($ro)
                <form method="POST" action="{{ route('tasks.checklist.store', $task) }}" class="mt-2 flex gap-2">
                    @csrf
                    <input name="title" class="field min-h-10 text-[15px]" required maxlength="255" placeholder="{{ __('ui.task.add_check') }}" aria-label="{{ __('ui.task.add_check') }}">
                    <button class="btn btn-sm shrink-0">{!! icon_svg('plus', 'size-4') !!}{{ __('ui.add') }}</button>
                </form>
            @endunless
        </section>

        {{-- Files --}}
        <section class="card">
            <h2 class="flex items-center gap-2 text-lg">{!! icon_svg('paperclip', 'size-5') !!}{{ __('ui.attachments.title') }}</h2>
            @include('partials.attachments', ['files' => $task->attachments, 'action' => $ro ? null : route('tasks.attachments.store', $task)])
        </section>

        {{-- Comments --}}
        <section class="card" id="comments">
            <h2 class="flex items-center gap-2 text-lg">{!! icon_svg('message-square', 'size-5') !!}{{ __('ui.comments.title') }}</h2>
            @include('partials.comments', ['comments' => $task->comments, 'action' => auth()->user()->hasRole('auditor') || $project->isArchived() ? null : route('tasks.comments.store', $task)])
        </section>

        {{-- History --}}
        <section class="card">
            <h2 class="flex items-center gap-2 text-lg">{!! icon_svg('history', 'size-5') !!}{{ __('ui.activity.title') }}</h2>
            <ul class="mt-2 space-y-2 text-sm">
                @foreach ($activities as $a)
                    <li><span class="text-muted tabular-nums">{{ local_dt($a->created_at) }}</span> · <b>{{ $a->user?->name ?? __('ui.activity.system') }}</b> {{ $a->describe() }}</li>
                @endforeach
            </ul>
        </section>
    </div>

    {{-- Properties --}}
    <aside class="space-y-4">
        <form method="POST" action="{{ route('tasks.update', $task) }}" class="card space-y-4">
            @csrf @method('PATCH')
            <div>
                <label class="label" for="status_id">{{ __('ui.task.fields.status_id') }}</label>
                <select class="field" id="status_id" name="status_id" @disabled($ro)>
                    @foreach ($statuses as $s)<option value="{{ $s->id }}" @selected($s->id === $task->status_id)>{{ $s->label() }}</option>@endforeach
                </select>
            </div>
            <div>
                <label class="label" for="assignee_id">{{ __('ui.task.fields.assignee_id') }}</label>
                <select class="field" id="assignee_id" name="assignee_id" @disabled($roOwner)>
                    <option value="">—</option>
                    @foreach ($people as $p)<option value="{{ $p->id }}" @selected($p->id === $task->assignee_id)>{{ $p->name }}</option>@endforeach
                    @if ($task->assignee && ! $people->contains('id', $task->assignee_id))<option value="{{ $task->assignee_id }}" selected>{{ $task->assignee->name }}</option>@endif
                </select>
            </div>
            <div>
                <label class="label" for="department_id">{{ __('ui.task.fields.department_id') }}</label>
                <select class="field" id="department_id" name="department_id" @disabled($roOwner)>
                    <option value="">—</option>
                    @foreach ($departments as $d)<option value="{{ $d->id }}" @selected($d->id === $task->department_id)>{{ $d->label() }}</option>@endforeach
                    @if ($task->department && ! $departments->contains('id', $task->department_id))<option value="{{ $task->department_id }}" selected>{{ $task->department->label() }}</option>@endif
                </select>
            </div>
            <div>
                <label class="label" for="priority">{{ __('ui.task.fields.priority') }}</label>
                <select class="field" id="priority" name="priority" @disabled($roOwner)>
                    @foreach (\App\Models\Task::PRIORITIES as $p)<option value="{{ $p }}" @selected($p === $task->priority)>{{ __('ui.priority.'.$p) }}</option>@endforeach
                </select>
            </div>
            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label class="label" for="start_date">{{ __('ui.task.fields.start_date') }}</label>
                    <input class="field px-2.5" type="date" id="start_date" name="start_date" value="{{ $task->start_date?->format('Y-m-d') }}" @disabled($ro)>
                </div>
                <div>
                    <label class="label" for="due_date">{{ __('ui.task.fields.due_date') }}</label>
                    <input @class(['field px-2.5', '!border-bad' => $task->isOverdue()]) type="date" id="due_date" name="due_date" value="{{ $task->due_date?->format('Y-m-d') }}" @disabled($ro)>
                </div>
            </div>
            <div>
                <label class="label" for="estimate_hours">{{ __('ui.task.fields.estimate_hours') }}</label>
                <input class="field" type="number" step="0.25" min="0" id="estimate_hours" name="estimate_hours" value="{{ $task->estimate_hours }}" @disabled($roOwner)>
            </div>
            @unless ($ro)<button class="btn-primary w-full">{{ __('ui.save') }}</button>@endunless
        </form>

        @if ($time['enabled'] || $time['total'])
            @include('tasks.partials.time')
        @endif

        <section class="card">
            <h2 class="flex items-center gap-2 text-base">{!! icon_svg('link', 'size-4') !!}{{ __('ui.task.depends_on') }}</h2>
            <p class="hint">{{ __('ui.task.depends_hint') }}</p>
            <ul class="mt-2 space-y-1">
                @forelse ($task->dependencies as $dep)
                    <li class="flex items-center gap-2">
                        <span class="size-2.5 rounded-full" style="background: {{ $dep->status->color }}"></span>
                        <a href="{{ route('tasks.show', $dep) }}" class="min-w-0 flex-1 truncate text-sm hover:underline"><span class="text-muted tabular-nums">#{{ $dep->number }}</span> {{ $dep->title }}</a>
                        @unless ($roOwner)
                            <form method="POST" action="{{ route('tasks.dependencies.destroy', [$task, $dep]) }}">@csrf @method('DELETE')<button class="icon-btn size-7" aria-label="{{ __('ui.remove') }}">{!! icon_svg('x', 'size-4') !!}</button></form>
                        @endunless
                    </li>
                @empty
                    <li class="text-sm text-muted">—</li>
                @endforelse
            </ul>
            @unless ($roOwner || $candidates->isEmpty())
                <form method="POST" action="{{ route('tasks.dependencies.store', $task) }}" class="mt-3 flex gap-2">
                    @csrf
                    <select name="depends_on_id" class="field min-h-10 text-sm" required aria-label="{{ __('ui.task.add_dependency') }}">
                        <option value="">{{ __('ui.task.add_dependency') }}…</option>
                        @foreach ($candidates as $c)<option value="{{ $c->id }}">#{{ $c->number }} {{ \Illuminate\Support\Str::limit($c->title, 50) }}</option>@endforeach
                    </select>
                    <button class="btn btn-sm shrink-0">{{ __('ui.add') }}</button>
                </form>
            @endunless
        </section>

        @unless ($roOwner)
            <form method="POST" action="{{ route('tasks.destroy', $task) }}" onsubmit="return confirm(@js(__('ui.task.confirm_delete')))">
                @csrf @method('DELETE')
                <button class="btn-danger btn-sm w-full">{!! icon_svg('trash-2', 'size-4') !!}{{ __('ui.task.delete') }}</button>
            </form>
        @endunless
    </aside>
</div>
@endsection
