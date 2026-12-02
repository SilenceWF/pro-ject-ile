<form method="GET" class="mt-4 flex flex-wrap items-center gap-2" x-data @change="$el.submit()">
    <input type="hidden" name="view" value="{{ $view }}">
    <div class="relative min-w-52 flex-1 sm:max-w-xs">
        <span class="pointer-events-none absolute start-3 top-1/2 -translate-y-1/2 text-muted">{!! icon_svg('search', 'size-4') !!}</span>
        <input type="search" name="q" value="{{ $filters['q'] }}" class="field min-h-10 ps-9 text-[15px]" placeholder="{{ __('ui.task.search') }}" aria-label="{{ __('ui.task.search') }}">
    </div>
    <select name="assignee" class="field min-h-10 !w-auto text-[15px]" aria-label="{{ __('ui.task.fields.assignee_id') }}">
        <option value="">{{ __('ui.filters.everyone') }}</option>
        <option value="me" @selected($filters['assignee'] === 'me')>{{ __('ui.filters.me') }}</option>
        @foreach ($people as $p)<option value="{{ $p->id }}" @selected((string) $filters['assignee'] === (string) $p->id)>{{ $p->name }}</option>@endforeach
    </select>
    @if ($departments->isNotEmpty())
        <select name="department" class="field min-h-10 !w-auto text-[15px]" aria-label="{{ __('ui.task.fields.department_id') }}">
            <option value="">{{ __('ui.filters.all_departments') }}</option>
            @foreach ($departments as $d)<option value="{{ $d->id }}" @selected((string) $filters['department'] === (string) $d->id)>{{ $d->label() }}</option>@endforeach
        </select>
    @endif
    <select name="priority" class="field min-h-10 !w-auto text-[15px]" aria-label="{{ __('ui.task.fields.priority') }}">
        <option value="">{{ __('ui.filters.any_priority') }}</option>
        @foreach (\App\Models\Task::PRIORITIES as $p)<option value="{{ $p }}" @selected($filters['priority'] === $p)>{{ __('ui.priority.'.$p) }}</option>@endforeach
    </select>
    @if ($view === 'list')
        <label class="chip"><input type="checkbox" name="done" value="1" class="accent-[var(--brand)]" @checked($filters['show_done'])>{{ __('ui.filters.show_done') }}</label>
    @endif
    @if (array_filter([$filters['q'], $filters['assignee'], $filters['department'], $filters['priority']]))
        <a href="{{ route('projects.show', [$project, 'view' => $view]) }}" class="btn-ghost btn-sm">{!! icon_svg('x', 'size-4') !!}{{ __('ui.filters.clear') }}</a>
    @endif
    <noscript><button class="btn btn-sm">{{ __('ui.filters.apply') }}</button></noscript>
</form>
