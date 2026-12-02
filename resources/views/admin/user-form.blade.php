@extends('layouts.app', ['title' => $user->exists ? $user->name : __('admin.users.new')])

@section('content')
@include('admin._nav')
@php($current = $user->exists ? $user->departments->mapWithKeys(fn ($d) => [$d->id => (bool) $d->pivot->is_lead]) : collect())
<div class="mx-auto max-w-2xl">
    <h1 class="text-3xl">{{ $user->exists ? $user->name : __('admin.users.new') }}</h1>
    <form method="POST" action="{{ $user->exists ? route('admin.users.update', $user) : route('admin.users.store') }}" class="card mt-5 space-y-5">
        @csrf
        @if ($user->exists) @method('PUT') @endif
        <div class="grid gap-4 sm:grid-cols-2">
            <div><label class="label" for="name">{{ __('admin.users.name') }}</label><input class="field" id="name" name="name" value="{{ old('name', $user->name) }}" required maxlength="120"></div>
            <div><label class="label" for="email">{{ __('ui.auth.email') }}</label><input class="field" type="email" id="email" name="email" value="{{ old('email', $user->email) }}" required></div>
            <div><label class="label" for="job_title">{{ __('admin.users.job_title') }}</label><input class="field" id="job_title" name="job_title" value="{{ old('job_title', $user->job_title) }}" maxlength="120"></div>
            <div>
                <label class="label" for="role">{{ __('admin.users.role') }}</label>
                <select class="field" id="role" name="role">
                    @foreach (\App\Models\User::ROLES as $r)<option value="{{ $r }}" @selected(old('role', $user->role) === $r)>{{ __('ui.roles.'.$r) }}</option>@endforeach
                </select>
            </div>
        </div>
        <div class="rounded-xl bg-soft p-3 text-sm text-muted">
            @foreach (\App\Models\User::ROLES as $r)<div><b class="text-ink">{{ __('ui.roles.'.$r) }}:</b> {{ __('admin.users.role_hints.'.$r) }}</div>@endforeach
        </div>
        <fieldset>
            <legend class="label">{{ __('ui.project.departments') }}</legend>
            <span class="hint -mt-1 mb-2">{{ __('admin.users.departments_hint') }}</span>
            <div class="divide-y divide-line rounded-xl border border-line">
                @foreach ($departments as $d)
                    <div class="flex items-center gap-3 px-3 py-2" x-data="{ on: @js($current->has($d->id)) }">
                        <label class="flex flex-1 cursor-pointer items-center gap-3">
                            <input type="checkbox" name="departments[]" value="{{ $d->id }}" x-model="on" class="size-4 accent-[var(--brand)]">
                            <span class="size-2.5 rounded-full" style="background: {{ $d->color }}"></span>{{ $d->label() }}
                        </label>
                        <label class="flex items-center gap-1.5 text-sm text-muted" x-show="on"><input type="checkbox" name="leads[]" value="{{ $d->id }}" class="accent-[var(--brand)]" @checked($current->get($d->id))>{{ __('admin.users.lead_of') }}</label>
                    </div>
                @endforeach
            </div>
        </fieldset>
        <label class="flex items-center gap-2 font-semibold"><input type="hidden" name="is_active" value="0"><input type="checkbox" name="is_active" value="1" class="size-4 accent-[var(--brand)]" @checked(old('is_active', $user->is_active))>{{ __('admin.users.active') }}</label>
        <div class="flex gap-2"><button class="btn-primary">{{ __('ui.save') }}</button><a href="{{ route('admin.users.index') }}" class="btn-ghost">{{ __('ui.cancel') }}</a></div>
    </form>
</div>
@endsection
