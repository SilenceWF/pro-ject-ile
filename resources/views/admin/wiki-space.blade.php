@extends('layouts.app', ['title' => $space->label()])

@section('content')
@include('admin._nav')
<a href="{{ route('admin.wiki.index') }}" class="text-sm font-bold text-muted hover:text-ink">← {{ __('wiki.admin.title') }}</a>
<div class="mt-2 flex flex-wrap items-end justify-between gap-3">
    <h1 class="text-3xl sm:text-4xl">{{ $space->label() }}</h1>
    <a href="{{ route('wiki.space', $space) }}" class="btn btn-sm">{!! icon_svg('book-open', 'size-4') !!}{{ __('wiki.admin.open') }}</a>
</div>

@php
    $rows = $space->members->map(fn ($m) => ['type' => $m->member_type, 'id' => $m->member_id, 'role' => $m->role])->values();
    $userOptions = $users->map(fn ($u) => ['id' => $u->id, 'label' => $u->name.' · '.$u->email])->values();
    $deptOptions = $departments->map(fn ($d) => ['id' => $d->id, 'label' => $d->label()])->values();
@endphp
<form method="POST" action="{{ route('admin.wiki.update', $space) }}" class="mt-6 grid items-start gap-6 lg:grid-cols-2"
    x-data="{ rows: @js($rows), users: @js($userOptions), depts: @js($deptOptions), add: '', label(r) { const list = r.type === 'user' ? this.users : this.depts; return list.find(o => o.id === r.id)?.label ?? '—'; } }">
    @csrf @method('PUT')
    <section class="card space-y-4">
        <h2 class="text-xl">{{ __('wiki.admin.details') }}</h2>
        @include('admin.partials.wiki-space-fields', ['space' => $space])
    </section>

    <section class="card">
        <h2 class="text-xl">{{ __('wiki.admin.members') }}</h2>
        <p class="mt-1 text-sm text-muted">{{ __('wiki.admin.members_lead') }}</p>
        <ul class="mt-3 divide-y divide-line">
            <template x-for="(r, i) in rows" :key="r.type + r.id">
                <li class="flex flex-wrap items-center gap-2 py-2">
                    <span class="shrink-0 text-muted" x-show="r.type === 'department'">{!! icon_svg('network', 'size-4') !!}</span>
                    <span class="shrink-0 text-muted" x-show="r.type === 'user'">{!! icon_svg('user-round', 'size-4') !!}</span>
                    <span class="min-w-0 flex-1 truncate font-semibold" x-text="label(r)"></span>
                    <input type="hidden" :name="'members[' + i + '][type]'" :value="r.type"><input type="hidden" :name="'members[' + i + '][id]'" :value="r.id">
                    <select :name="'members[' + i + '][role]'" x-model="r.role" class="field min-h-9 w-auto py-0 text-sm" aria-label="{{ __('wiki.admin.role') }}">
                        <option value="editor">{{ __('wiki.roles.editor') }}</option><option value="reader">{{ __('wiki.roles.reader') }}</option>
                    </select>
                    <button type="button" class="icon-btn hover:!text-bad" @click="rows.splice(i, 1)" aria-label="{{ __('ui.remove') }}">{!! icon_svg('x', 'size-4') !!}</button>
                </li>
            </template>
            <li x-show="!rows.length" class="py-2 text-sm text-muted">{{ __('wiki.admin.no_members') }}</li>
        </ul>
        <div class="mt-3 flex gap-2">
            <select x-model="add" class="field min-h-10 text-sm" aria-label="{{ __('wiki.admin.add_member') }}">
                <option value="">{{ __('wiki.admin.add_member') }}…</option>
                <optgroup label="{{ __('admin.nav.departments') }}"><template x-for="d in depts" :key="'d' + d.id"><option :value="'department:' + d.id" x-text="d.label"></option></template></optgroup>
                <optgroup label="{{ __('admin.nav.users') }}"><template x-for="u in users" :key="'u' + u.id"><option :value="'user:' + u.id" x-text="u.label"></option></template></optgroup>
            </select>
            <button type="button" class="btn btn-sm shrink-0" :disabled="!add" @click="const [t, id] = add.split(':'); if (!rows.some(r => r.type === t && r.id === +id)) rows.push({ type: t, id: +id, role: 'editor' }); add = ''">{{ __('ui.add') }}</button>
        </div>
    </section>

    <div class="flex flex-wrap gap-2 lg:col-span-2">
        <button class="btn-primary">{{ __('ui.save') }}</button>
    </div>
</form>

@if ($space->pages()->withTrashed()->doesntExist())
    <form method="POST" action="{{ route('admin.wiki.destroy', $space) }}" class="mt-8 border-t border-line pt-5" onsubmit="return confirm(@js(__('wiki.admin.confirm_delete')))">
        @csrf @method('DELETE')<button class="btn-danger btn-sm">{!! icon_svg('trash-2', 'size-4') !!}{{ __('wiki.admin.delete') }}</button>
    </form>
@endif
@endsection
