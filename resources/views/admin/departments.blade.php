@extends('layouts.app', ['title' => __('admin.nav.departments')])

@section('content')
@include('admin._nav')
<h1 class="text-3xl sm:text-4xl">{{ __('admin.departments.title') }}</h1>
<p class="mt-2 max-w-3xl text-muted">{{ __('admin.departments.lead') }}</p>

<div class="mt-6 grid gap-3 lg:grid-cols-2">
    @foreach ($departments as $d)
        <form method="POST" action="{{ route('admin.departments.update', $d) }}" class="card space-y-3" x-data="{ open: false }">
            @csrf @method('PUT')
            <div class="flex items-center gap-3">
                <span class="size-4 rounded-full" style="background: {{ $d->color }}"></span>
                <h2 class="flex-1 truncate text-lg">{{ $d->label() }}</h2>
                <span class="text-sm text-muted">{{ trans_choice('ui.project.people_count', $d->users->count()) }}</span>
                <button type="button" class="icon-btn" @click="open = !open" :aria-expanded="open" aria-label="{{ __('ui.edit') }}">{!! icon_svg('pencil', 'size-4') !!}</button>
            </div>
            <div class="flex flex-wrap gap-1">
                @foreach ($d->users as $u)<span class="tag">@if ($u->pivot->is_lead){!! icon_svg('star', 'size-3') !!}@endif{{ $u->name }}</span>@endforeach
            </div>
            @if ($d->notify_email)<div class="text-sm text-muted">{!! icon_svg('mail', 'inline size-4 align-[-3px]') !!} {{ $d->notify_email }}</div>@endif
            <div x-show="open" x-cloak class="space-y-3 border-t border-line pt-3">
                @include('admin.partials.department-fields', ['d' => $d])
                <div class="flex justify-between gap-2">
                    <button class="btn-primary btn-sm">{{ __('ui.save') }}</button>
                    <button type="submit" form="del-{{ $d->id }}" class="btn-danger btn-sm">{{ __('ui.delete') }}</button>
                </div>
            </div>
        </form>
        <form id="del-{{ $d->id }}" method="POST" action="{{ route('admin.departments.destroy', $d) }}" onsubmit="return confirm(@js(__('admin.departments.confirm_delete')))" class="hidden">@csrf @method('DELETE')</form>
    @endforeach
</div>

<form method="POST" action="{{ route('admin.departments.store') }}" class="card mt-6 max-w-2xl space-y-3">
    @csrf
    <h2 class="text-lg">{{ __('admin.departments.new') }}</h2>
    @include('admin.partials.department-fields', ['d' => new \App\Models\Department(['color' => '#64748B'])])
    <button class="btn-primary btn-sm">{!! icon_svg('plus', 'size-4') !!}{{ __('ui.add') }}</button>
</form>
@endsection
