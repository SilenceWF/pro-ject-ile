@extends('layouts.app', ['title' => __('ui.nav.requests')])

@section('content')
<h1 class="text-3xl sm:text-4xl">{{ __('ui.nav.requests') }}</h1>
<p class="mt-2 max-w-2xl text-muted">{{ __('ui.request.index_lead') }}</p>

@if ($coordinated->isNotEmpty())
    <div class="mt-5 flex flex-wrap gap-2">
        @foreach ($coordinated as $p)
            <a href="{{ route('requests.coordination', $p) }}" class="btn-dark">{!! icon_svg('layout-dashboard', 'size-4') !!}{{ __('ui.request.coordination') }}: {{ $p->label() }}</a>
        @endforeach
    </div>
@endif

<section class="mt-8">
    <h2 class="text-xl">{{ __('ui.request.new_title') }}</h2>
    <div class="mt-3 grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
        @forelse ($processes as $p)
            <a href="{{ route('requests.create', $p) }}" class="card-click flex items-start gap-3">
                <span class="mt-0.5 flex size-10 shrink-0 items-center justify-center rounded-xl" style="background: {{ $p->definition()->color() }}; color: {{ contrast_color($p->definition()->color()) }}">{!! icon_svg('file-plus-2', 'size-5') !!}</span>
                <span><span class="block text-lg font-extrabold">{{ $p->label() }}</span><span class="text-sm text-muted">{{ $p->definition()->description() }}</span></span>
            </a>
        @empty
            <div class="rounded-2xl border border-dashed border-line p-6 text-muted sm:col-span-3">{{ __('ui.request.no_processes') }}</div>
        @endforelse
    </div>
</section>

@if ($questions->isNotEmpty() || $tasks->isNotEmpty())
    <section class="mt-8">
        <h2 class="text-xl text-warn">{{ __('ui.request.asked_title') }}</h2>
        <div class="mt-3 grid gap-3">
            @foreach ($questions as $p)
                <form method="POST" action="{{ route('requests.reply', $p) }}" class="card">
                    @csrf
                    <div class="text-[13px] text-muted tabular-nums">{{ $p->key }} · {{ $p->title }}</div>
                    <p class="prose-app mt-1 font-semibold">{{ $p->info_request }}</p>
                    <textarea name="answer" required maxlength="10000" class="field mt-3 min-h-20 py-2.5" placeholder="{{ __('ui.request.answer_placeholder') }}" aria-label="{{ __('ui.request.answer_placeholder') }}"></textarea>
                    <button class="btn-primary btn-sm mt-2">{!! icon_svg('send', 'size-4') !!}{{ __('ui.request.send_answer') }}</button>
                </form>
            @endforeach
            @foreach ($tasks as $t)
                @php($t->setRelation('project', $t->project))
                <div class="card !p-3">@include('partials.task-row', ['task' => $t, 'showProject' => true])</div>
            @endforeach
        </div>
    </section>
@endif

<section class="mt-8">
    <h2 class="text-xl">{{ __('ui.request.mine') }}</h2>
    <div class="mt-3 grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
        @forelse ($mine as $p)
            <a href="{{ route('projects.show', [$p, 'view' => 'request']) }}" @class(['card-click block !p-5', '!border-brand' => session('sent') === $p->key])>
                <div class="flex items-center justify-between gap-2 text-[13px] text-muted"><span class="tabular-nums">{{ $p->key }} · {{ local_dt($p->created_at, 'd/m/Y') }}</span>@include('partials.request-status', ['status' => $p->request_status])</div>
                <h3 class="mt-1 truncate text-lg">{{ $p->title }}</h3>
                <div class="text-sm text-muted">{{ $p->definition()->name() }}</div>
                @include('partials.stage-rail', ['p' => $p])
                @if ($p->next_action && ! in_array($p->request_status, ['done', 'rejected'], true))
                    <div class="mt-2 truncate text-sm"><span class="text-muted">{{ __('ui.project.next') }}:</span> {{ $p->next_action }}@if ($p->next_action_due) · {{ local_date($p->next_action_due, 'd/m') }}@endif</div>
                @endif
            </a>
        @empty
            <div class="rounded-2xl border border-dashed border-line p-6 text-muted sm:col-span-3">{{ __('ui.request.none_mine') }}</div>
        @endforelse
    </div>
</section>
@endsection
