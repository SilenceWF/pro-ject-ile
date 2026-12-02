<div class="card !p-0">
    <ul class="divide-y divide-line">
        @forelse ($activities as $a)
            <li class="flex gap-3 px-4 py-3">
                <span class="avatar mt-0.5">{{ $a->user?->initials() ?? '·' }}</span>
                <div class="min-w-0 flex-1">
                    <div><span class="font-bold">{{ $a->user?->name ?? __('ui.activity.system') }}</span> {{ $a->describe() }}</div>
                    <div class="text-[13px] text-muted">{{ local_dt($a->created_at) }}
                        @if ($a->task) · <a class="underline" href="{{ route('tasks.show', $a->task) }}">{{ $project->key }}-{{ $a->task->number }}</a>@endif
                    </div>
                </div>
            </li>
        @empty
            <li class="p-6 text-muted">{{ __('ui.activity.none') }}</li>
        @endforelse
    </ul>
</div>
<div class="mt-4">{{ $activities->links() }}</div>
