@extends('layouts.app', ['title' => __('admin.entra.pending_title')])

@section('content')
@include('admin._nav')
<h1 class="text-3xl sm:text-4xl">{{ __('admin.entra.pending_title') }}</h1>
<p class="mt-2 max-w-3xl text-muted">{{ __('admin.entra.pending_lead') }}</p>
<p class="mt-2 text-sm text-muted">{{ __('admin.entra.last_run') }}: <span class="font-bold">{{ ($lastRun['ran_at'] ?? null) ? local_dt($lastRun['ran_at']) : __('admin.entra.never') }}</span></p>

<nav class="mt-5 flex gap-2">
    @foreach (['pending', 'ignored'] as $t)
        <a href="{{ route('admin.entra.pending', $t === 'ignored' ? ['tab' => 'ignored'] : []) }}" class="{{ $tab === $t ? 'chip-on' : 'chip' }}">
            {{ __('admin.entra.tab_'.$t) }} <span class="opacity-70">({{ $counts[$t] ?? 0 }})</span>
        </a>
    @endforeach
</nav>

@if ($tab === 'pending')
    <form method="POST" action="{{ route('admin.entra.approve') }}" class="mt-4" x-data="{ all: false }">
        @csrf
        @if ($candidates->isNotEmpty())
            <div class="card grid gap-3 sm:grid-cols-2">
                <div>
                    <label class="label" for="r">{{ __('admin.users.role') }}</label>
                    <select class="field" id="r" name="role">
                        @foreach (\App\Models\User::ROLES as $role)<option value="{{ $role }}" @selected(old('role', 'member') === $role)>{{ __('ui.roles.'.$role) }}</option>@endforeach
                    </select>
                </div>
                <div>
                    <span class="label">{{ __('admin.entra.extra_departments') }}</span>
                    <div class="flex flex-wrap gap-1.5">
                        @foreach ($departments as $d)
                            <label class="chip has-checked:border-header has-checked:bg-header has-checked:text-white"><input type="checkbox" name="departments[]" value="{{ $d->id }}" class="sr-only">{{ $d->label() }}</label>
                        @endforeach
                    </div>
                </div>
                <div class="flex flex-wrap gap-2 sm:col-span-2">
                    <button class="btn-dark">{!! icon_svg('user-plus', 'size-5') !!}{{ __('admin.entra.add_selected') }}</button>
                    <button class="btn-ghost" formaction="{{ route('admin.entra.ignore') }}" formnovalidate>{!! icon_svg('eye-off', 'size-5') !!}{{ __('admin.entra.ignore_selected') }}</button>
                </div>
            </div>
        @endif

        <div class="card mt-4 overflow-x-auto !p-0">
            <table class="table-clean">
                <thead><tr>
                    <th class="w-10">@if ($candidates->isNotEmpty())<input type="checkbox" class="size-5 accent-[var(--brand)]" x-model="all" @change="$root.querySelectorAll('input[name=\'ids[]\']').forEach(c => c.checked = all)" aria-label="{{ __('admin.entra.select_all') }}">@endif</th>
                    <th>{{ __('admin.users.name') }}</th><th>{{ __('admin.entra.job_title') }}</th><th>{{ __('admin.entra.entra_department') }}</th><th>{{ __('admin.entra.department') }}</th><th>{{ __('admin.entra.first_seen') }}</th>
                </tr></thead>
                <tbody>
                @forelse ($candidates as $c)
                    <tr>
                        <td><input type="checkbox" name="ids[]" value="{{ $c->id }}" id="c{{ $c->id }}" class="size-5 accent-[var(--brand)]" @checked(in_array($c->id, (array) old('ids', [])))></td>
                        <td><label for="c{{ $c->id }}" class="cursor-pointer"><span class="font-bold">{{ $c->name }}</span><br><span class="text-xs break-all text-muted">{{ $c->address() }}</span></label></td>
                        <td class="text-muted">{{ $c->job_title ?? '—' }}</td>
                        <td class="text-muted">{{ $c->department_hint ?? '—' }}</td>
                        <td>
                            <select name="department[{{ $c->id }}]" class="field min-h-9 !w-auto text-sm" aria-label="{{ __('admin.entra.department') }}">
                                <option value="">—</option>
                                @foreach ($departments as $d)<option value="{{ $d->id }}" @selected($c->suggested === $d->id)>{{ $d->label() }}</option>@endforeach
                            </select>
                        </td>
                        <td class="whitespace-nowrap text-muted">{{ local_dt($c->first_seen_at, 'd/m/Y') }}</td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="!py-10 text-center text-muted">{{ __('admin.entra.empty') }}</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </form>
@else
    <div class="card mt-4 overflow-x-auto !p-0">
        <table class="table-clean">
            <thead><tr><th>{{ __('admin.users.name') }}</th><th>{{ __('admin.entra.job_title') }}</th><th>{{ __('admin.audit.when') }}</th><th></th></tr></thead>
            <tbody>
            @forelse ($candidates as $c)
                <tr>
                    <td><span class="font-bold">{{ $c->name }}</span><br><span class="text-xs break-all text-muted">{{ $c->address() }}</span></td>
                    <td class="text-muted">{{ $c->job_title ?? '—' }}</td>
                    <td class="whitespace-nowrap text-muted">{{ local_dt($c->decided_at, 'd/m/Y') }}</td>
                    <td class="text-end"><form method="POST" action="{{ route('admin.entra.restore', $c) }}">@csrf<button class="btn-ghost btn-sm">{!! icon_svg('undo-2', 'size-4') !!}{{ __('admin.entra.restore') }}</button></form></td>
                </tr>
            @empty
                <tr><td colspan="4" class="!py-10 text-center text-muted">{{ __('admin.entra.empty_ignored') }}</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
@endif
@endsection
