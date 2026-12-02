@php($editable = $canEdit && ! $project->isArchived())
@if ($editable)
    @include('projects.partials.quick-add', ['class' => 'card !p-3'])
@endif

@if ($tree->isEmpty())
    <div class="mt-4 rounded-2xl border border-dashed border-line p-8 text-center text-muted">{{ $tasks->isEmpty() ? __('ui.task.none_yet') : __('ui.task.none_match') }}</div>
@else
    <div class="card mt-4 overflow-x-auto !p-0">
        <table class="table-clean table-stack">
            <thead><tr>
                <th>{{ __('ui.task.fields.title') }}</th>
                <th>{{ __('ui.task.fields.status_id') }}</th>
                <th>{{ __('ui.task.fields.assignee_id') }}</th>
                <th>{{ __('ui.task.fields.priority') }}</th>
                <th>{{ __('ui.task.fields.due_date') }}</th>
            </tr></thead>
            <tbody>
                @foreach ($tree as $node)
                    @include('projects.partials.list-row', ['task' => $node['task'], 'depth' => 0])
                    @foreach ($node['children'] as $child)
                        @include('projects.partials.list-row', ['task' => $child, 'depth' => 1])
                    @endforeach
                @endforeach
            </tbody>
        </table>
    </div>
@endif
