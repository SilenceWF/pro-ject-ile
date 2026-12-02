@extends('layouts.app', ['title' => $def->name()])

@section('content')
<div class="mx-auto max-w-3xl">
    <a href="{{ route('requests.index') }}" class="text-sm font-bold text-muted hover:text-ink">← {{ __('ui.nav.requests') }}</a>
    <h1 class="mt-2 text-3xl sm:text-4xl">{{ $def->name() }}</h1>
    <p class="mt-2 text-muted">{{ $def->description() ?: __('ui.request.form_lead') }} {{ __('ui.request.form_required') }}</p>

    @include('requests.partials.form-body')
</div>
@endsection
