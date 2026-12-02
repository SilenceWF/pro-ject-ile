@php
    $memberUsers = \App\Models\User::whereIn('id', $project->members->where('member_type', 'user')->pluck('member_id'))->get()->keyBy('id');
    $memberDepartments = \App\Models\Department::whereIn('id', $project->members->where('member_type', 'department')->pluck('member_id'))->get()->keyBy('id');
    $files = $project->attachments()->with('user')->get();
    $comments = $project->comments()->with('user')->get();
@endphp
<div class="flex items-center justify-between gap-3">
    <h2 class="text-2xl">{{ __('ui.project.team_files') }}</h2>
    <button type="button" class="icon-btn" @click="panel = false" aria-label="{{ __('ui.close') }}">{!! icon_svg('x', 'size-5') !!}</button>
</div>

@if ($project->description)
    <div class="prose-app mt-4 text-ink">{{ $project->description }}</div>
@endif

<section class="mt-6">
    <h3 class="text-base">{{ __('ui.project.members') }}</h3>
    <ul class="mt-2 divide-y divide-line">
        @foreach ($project->members->sortBy(fn ($m) => [$m->member_type === 'user', array_search($m->role, \App\Models\Project::ROLES)]) as $m)
            @php($model = $m->member_type === 'user' ? $memberUsers->get($m->member_id) : $memberDepartments->get($m->member_id))
            @continue(! $model)
            <li class="flex items-center gap-3 py-2">
                @if ($m->member_type === 'user')
                    <span class="avatar">{{ $model->initials() }}</span><span class="min-w-0 flex-1 truncate">{{ $model->name }}</span>
                @else
                    <span class="inline-flex size-7 items-center justify-center rounded-full" style="background: {{ $model->color }}; color: {{ $model->textColor() }}">{!! icon_svg('users', 'size-3.5') !!}</span>
                    <span class="min-w-0 flex-1 truncate">{{ $model->label() }} <span class="text-sm text-muted">· {{ trans_choice('ui.project.people_count', $model->users()->count()) }}</span></span>
                @endif
                <span class="tag">{{ __('ui.project.roles.'.$m->role) }}</span>
                @if ($canManage)
                    <form method="POST" action="{{ route('projects.members.destroy', [$project, $m]) }}">
                        @csrf @method('DELETE')
                        <button class="icon-btn" title="{{ __('ui.remove') }}" aria-label="{{ __('ui.remove') }}">{!! icon_svg('x', 'size-4') !!}</button>
                    </form>
                @endif
            </li>
        @endforeach
    </ul>
    @if ($canManage)
        <form method="POST" action="{{ route('projects.members.store', $project) }}" class="mt-3 grid gap-2 sm:grid-cols-[minmax(0,1fr)_8rem_auto]">
            @csrf
            <select name="member" class="field" required aria-label="{{ __('ui.project.add_member') }}">
                <option value="">{{ __('ui.project.add_member') }}…</option>
                <optgroup label="{{ __('ui.project.departments') }}">
                    @foreach (\App\Models\Department::orderBy('sort_order')->get() as $d)<option value="department:{{ $d->id }}">{{ $d->label() }}</option>@endforeach
                </optgroup>
                <optgroup label="{{ __('ui.project.people') }}">
                    @foreach (\App\Models\User::where('is_active', true)->orderBy('name')->get(['id', 'name']) as $u)<option value="user:{{ $u->id }}">{{ $u->name }}</option>@endforeach
                </optgroup>
            </select>
            <select name="role" class="field" aria-label="{{ __('ui.project.role') }}">
                @foreach (\App\Models\Project::ROLES as $r)<option value="{{ $r }}" @selected($r === 'editor')>{{ __('ui.project.roles.'.$r) }}</option>@endforeach
            </select>
            <button class="btn-dark">{{ __('ui.add') }}</button>
        </form>
        <p class="hint">{{ __('ui.project.roles_hint') }}</p>
    @endif
</section>

<section class="mt-8">
    <h3 class="text-base">{{ __('ui.attachments.title') }}</h3>
    @include('partials.attachments', ['files' => $files, 'action' => $canEdit && ! $project->isArchived() ? route('projects.attachments.store', $project) : null])
</section>

<section class="mt-8" id="comments">
    <h3 class="text-base">{{ __('ui.comments.project_title') }}</h3>
    @include('partials.comments', ['comments' => $comments, 'action' => ! auth()->user()->hasRole('auditor') && ! $project->isArchived() ? route('projects.comments.store', $project) : null])
</section>
