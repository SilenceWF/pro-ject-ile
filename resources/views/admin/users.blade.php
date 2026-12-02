@extends('layouts.app', ['title' => __('admin.nav.users')])

@section('content')
@include('admin._nav')
<div class="flex flex-wrap items-end justify-between gap-4">
    <div><h1 class="text-3xl sm:text-4xl">{{ __('admin.users.title') }}</h1><p class="mt-2 max-w-3xl text-muted">{{ __('admin.users.lead') }}</p></div>
    <div class="flex flex-wrap gap-2">
    @if (\App\Models\EntraCandidate::pending()->exists())
        <a href="{{ route('admin.entra.pending') }}" class="btn">{!! icon_svg('cloud-download', 'size-5') !!}{{ trans_choice('admin.entra.badge', $n = \App\Models\EntraCandidate::pending()->count(), ['count' => $n]) }}</a>
    @endif
    <a href="{{ route('admin.import') }}" class="btn">{!! icon_svg('file-spreadsheet', 'size-5') !!}{{ __('admin.import.title') }}</a>
    <a href="{{ route('admin.users.create') }}" class="btn-primary">{!! icon_svg('user-plus', 'size-5') !!}{{ __('admin.users.new') }}</a>
    </div>
</div>
<form method="GET" class="mt-5 flex flex-wrap items-center gap-2" x-data @change="$el.submit()">
    <input type="search" name="q" value="{{ $q }}" class="field max-w-xs" placeholder="{{ __('admin.users.search') }}" aria-label="{{ __('admin.users.search') }}">
    <select name="department" class="field !w-auto" aria-label="{{ __('ui.project.departments') }}">
        <option value="">{{ __('ui.filters.all_departments') }}</option>
        <option value="none" @selected(request('department') === 'none')>{{ __('admin.users.no_department') }}</option>
        @foreach ($departments as $d)<option value="{{ $d->id }}" @selected((string) request('department') === (string) $d->id)>{{ $d->label() }}</option>@endforeach
    </select>
    <label class="chip"><input type="checkbox" name="inactive" value="1" class="accent-[var(--brand)]" @checked(request()->boolean('inactive'))>{{ __('admin.users.show_inactive') }}</label>
</form>
<div class="card mt-4 overflow-x-auto !p-0">
    <table class="table-clean table-stack">
        <thead><tr><th>{{ __('admin.users.name') }}</th><th>{{ __('admin.users.role') }}</th><th>{{ __('ui.project.departments') }}</th><th>{{ __('admin.users.last_login') }}</th><th></th></tr></thead>
        <tbody>
            @foreach ($users as $u)
                <tr @class(['opacity-50' => ! $u->is_active])>
                    <td data-l="{{ __('admin.users.name') }}"><div class="font-bold">{{ $u->name }}</div><div class="text-[13px] text-muted">{{ $u->email }}@if ($u->job_title) · {{ $u->job_title }}@endif</div></td>
                    <td data-l="{{ __('admin.users.role') }}"><span class="tag">{{ __('ui.roles.'.$u->role) }}</span></td>
                    <td data-l="{{ __('ui.project.departments') }}">
                        <div class="flex flex-wrap gap-1">
                            @foreach ($u->departments as $d)
                                <span class="tag" style="background: {{ $d->color }}; color: {{ $d->textColor() }}">@if ($d->pivot->is_lead){!! icon_svg('star', 'size-3') !!}@endif{{ $d->label() }}</span>
                            @endforeach
                        </div>
                    </td>
                    <td data-l="{{ __('admin.users.last_login') }}" class="text-sm text-muted tabular-nums">{{ local_dt($u->last_login_at) }}</td>
                    <td><a href="{{ route('admin.users.edit', $u) }}" class="btn btn-sm">{!! icon_svg('pencil', 'size-4') !!}{{ __('ui.edit') }}</a></td>
                </tr>
            @endforeach
        </tbody>
    </table>
</div>
<div class="mt-4">{{ $users->links() }}</div>
@endsection
