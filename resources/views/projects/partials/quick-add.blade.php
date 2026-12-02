{{-- Add a task in one line. $statusId optional (board columns). --}}
<form method="POST" action="{{ route('tasks.store', $project) }}" class="{{ $class ?? '' }}" x-data="{ more: false }">
    @csrf
    @isset($statusId)<input type="hidden" name="status_id" value="{{ $statusId }}">@endisset
    <div class="flex gap-2">
        <input name="title" class="field min-h-10 text-[15px]" required maxlength="255" placeholder="{{ __('ui.task.quick_add') }}" aria-label="{{ __('ui.task.quick_add') }}">
        <button type="button" class="icon-btn shrink-0 border border-line" @click="more = !more" :aria-expanded="more" title="{{ __('ui.task.more_fields') }}">{!! icon_svg('sliders-horizontal', 'size-4') !!}</button>
        <button class="btn-primary btn-sm shrink-0">{!! icon_svg('plus', 'size-4') !!}<span class="sr-only">{{ __('ui.add') }}</span></button>
    </div>
    <div x-show="more" x-cloak class="mt-2 grid gap-2 sm:grid-cols-2">
        <select name="assignee_id" class="field min-h-10 text-[15px]" aria-label="{{ __('ui.task.fields.assignee_id') }}">
            <option value="">{{ __('ui.task.fields.assignee_id') }}: —</option>
            @foreach ($people as $p)<option value="{{ $p->id }}">{{ $p->name }}</option>@endforeach
        </select>
        <select name="department_id" class="field min-h-10 text-[15px]" aria-label="{{ __('ui.task.fields.department_id') }}">
            <option value="">{{ __('ui.task.fields.department_id') }}: —</option>
            @foreach ($departments as $d)<option value="{{ $d->id }}">{{ $d->label() }}</option>@endforeach
        </select>
        <label class="text-sm text-muted">{{ __('ui.task.fields.start_date') }}<input type="date" name="start_date" class="field min-h-10 text-[15px]"></label>
        <label class="text-sm text-muted">{{ __('ui.task.fields.due_date') }}<input type="date" name="due_date" class="field min-h-10 text-[15px]"></label>
        <select name="priority" class="field min-h-10 text-[15px]" aria-label="{{ __('ui.task.fields.priority') }}">
            @foreach (\App\Models\Task::PRIORITIES as $pr)<option value="{{ $pr }}" @selected($pr === 'normal')>{{ __('ui.priority.'.$pr) }}</option>@endforeach
        </select>
    </div>
</form>
