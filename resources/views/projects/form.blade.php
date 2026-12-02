@extends('layouts.app', ['title' => $project->exists ? $project->title : __('ui.project.new')])

@section('content')
<div class="mx-auto max-w-3xl">
    @if ($project->exists)
        <a href="{{ route('projects.show', $project) }}" class="text-sm font-bold text-muted hover:text-ink">← {{ $project->title }}</a>
    @endif
    <h1 class="mt-2 text-3xl">{{ $project->exists ? __('ui.project.edit') : __('ui.project.new') }}</h1>

    <form method="POST" action="{{ $project->exists ? route('projects.update', $project) : route('projects.store') }}" class="card mt-6 space-y-5"
        x-data="{ title: @js(old('title', $project->title)), key: @js(old('key', $project->key)), touched: {{ $project->exists ? 'true' : 'false' }},
            suggest() { if (this.touched) return; const s = this.title.normalize('NFD').replace(/[̀-ͯ]/g, '').toUpperCase().replace(/[^A-Z0-9 ]/g, ' ').trim().split(/\s+/).filter(Boolean);
                this.key = (s.length > 1 ? s.map(w => w[0]).join('') : (s[0] || '').slice(0, 4)).slice(0, 6) } }">
        @csrf
        @if ($project->exists) @method('PUT') @endif

        <div class="grid gap-4 sm:grid-cols-[1fr_10rem]">
            <div>
                <label class="label" for="title">{{ __('ui.project.fields.title') }} <span class="text-brand">*</span></label>
                <input class="field" id="title" name="title" x-model="title" @input="suggest()" required maxlength="160" autofocus>
            </div>
            <div>
                <label class="label" for="key">{{ __('ui.project.fields.key') }} <span class="text-brand">*</span></label>
                <input class="field uppercase" id="key" name="key" x-model="key" @input="touched = true" required maxlength="12" pattern="[A-Za-z][A-Za-z0-9]*">
                <span class="hint">{{ __('ui.project.key_hint') }}</span>
            </div>
        </div>

        <div>
            <label class="label" for="description">{{ __('ui.project.fields.description') }}</label>
            <textarea class="field min-h-28 py-2.5" id="description" name="description" rows="4">{{ old('description', $project->description) }}</textarea>
        </div>

        <div class="grid gap-4 sm:grid-cols-2">
            <div>
                <label class="label" for="owner_id">{{ __('ui.project.fields.owner') }}</label>
                <select class="field" id="owner_id" name="owner_id">
                    <option value="">—</option>
                    @foreach ($users as $u)
                        <option value="{{ $u->id }}" @selected((int) old('owner_id', $project->owner_id) === $u->id)>{{ $u->name }}</option>
                    @endforeach
                </select>
                <span class="hint">{{ __('ui.project.owner_hint') }}</span>
            </div>
            <div>
                <label class="label" for="status">{{ __('ui.project.fields.status') }}</label>
                <select class="field" id="status" name="status">
                    @foreach (\App\Models\Project::STATUSES as $s)
                        <option value="{{ $s }}" @selected(old('status', $project->status) === $s)>{{ __('ui.project.statuses.'.$s) }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="label" for="start_date">{{ __('ui.project.fields.start_date') }}</label>
                <input class="field" type="date" id="start_date" name="start_date" value="{{ old('start_date', $project->start_date?->format('Y-m-d')) }}">
            </div>
            <div>
                <label class="label" for="due_date">{{ __('ui.project.fields.due_date') }}</label>
                <input class="field" type="date" id="due_date" name="due_date" value="{{ old('due_date', $project->due_date?->format('Y-m-d')) }}">
            </div>
        </div>

        <fieldset>
            <legend class="label">{{ __('ui.project.fields.visibility') }}</legend>
            <div class="grid gap-2 sm:grid-cols-2">
                @foreach (['members' => 'lock', 'public' => 'globe'] as $v => $icon)
                    <label class="flex cursor-pointer items-start gap-3 rounded-xl border border-line p-3 has-checked:border-brand has-checked:bg-brand-soft">
                        <input type="radio" name="visibility" value="{{ $v }}" class="mt-1 accent-[var(--brand)]" @checked(old('visibility', $project->visibility) === $v)>
                        <span><span class="flex items-center gap-1.5 font-bold">{!! icon_svg($icon, 'size-4') !!}{{ __('ui.project.visibility.'.$v) }}</span>
                            <span class="text-sm text-muted">{{ __('ui.project.visibility.'.$v.'_hint') }}</span></span>
                    </label>
                @endforeach
            </div>
        </fieldset>

        <div>
            <span class="label">{{ __('ui.project.fields.color') }}</span>
            <div class="flex flex-wrap items-center gap-2">
                @foreach (['#F08A24', '#3A1838', '#2563EB', '#16A34A', '#DC2626', '#0891B2', '#9333EA', '#64748B'] as $c)
                    <label class="cursor-pointer">
                        <input type="radio" name="color" value="{{ $c }}" class="peer sr-only" @checked(strtoupper(old('color', $project->color)) === $c)>
                        <span class="block size-8 rounded-full ring-offset-2 ring-offset-surface peer-checked:ring-3 peer-checked:ring-ink peer-focus-visible:ring-3 peer-focus-visible:ring-brand" style="background: {{ $c }}" title="{{ $c }}"></span>
                    </label>
                @endforeach
            </div>
        </div>

        @unless ($project->exists)
            <div>
                <span class="label">{{ __('ui.project.fields.departments') }}</span>
                <span class="hint -mt-1 mb-2">{{ __('ui.project.departments_hint') }}</span>
                <div class="flex flex-wrap gap-2">
                    @foreach ($allDepartments as $d)
                        <label class="cursor-pointer">
                            <input type="checkbox" name="departments[]" value="{{ $d->id }}" class="peer sr-only" @checked(in_array($d->id, (array) old('departments', [])))>
                            <span class="chip peer-checked:border-header peer-checked:bg-header peer-checked:text-white peer-focus-visible:ring-3 peer-focus-visible:ring-brand dark:peer-checked:border-brand dark:peer-checked:bg-brand dark:peer-checked:text-on-brand">
                                <span class="size-2.5 rounded-full" style="background: {{ $d->color }}"></span>{{ $d->label() }}
                            </span>
                        </label>
                    @endforeach
                </div>
            </div>
        @endunless

        <div class="flex flex-wrap gap-2 pt-2">
            <button class="btn-primary">{{ $project->exists ? __('ui.save') : __('ui.project.create') }}</button>
            <a href="{{ $project->exists ? route('projects.show', $project) : route('projects.index') }}" class="btn-ghost">{{ __('ui.cancel') }}</a>
        </div>
    </form>

    @if ($project->exists && auth()->user()->isAdmin())
        <form method="POST" action="{{ route('projects.destroy', $project) }}" class="card mt-6 border-bad/40" x-data="{ v: '' }">
            @csrf @method('DELETE')
            <h2 class="text-lg text-bad">{{ __('ui.project.delete') }}</h2>
            <p class="mt-1 text-sm text-muted">{{ __('ui.project.delete_lead', ['key' => $project->key]) }}</p>
            <div class="mt-3 flex flex-wrap gap-2">
                <input class="field max-w-48" name="confirm" x-model="v" placeholder="{{ $project->key }}" aria-label="{{ __('ui.project.delete_confirm') }}">
                <button class="btn-danger" :disabled="v !== @js($project->key)">{{ __('ui.project.delete') }}</button>
            </div>
        </form>
    @endif
</div>
@endsection
