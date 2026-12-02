@php
    $def = $request['def'];
    $status = $project->request_status;
    $open = ! in_array($status, ['done', 'rejected'], true);
    $steer = $canManage && $open;
    $at = $def->stageIndex($project->stage_key);
    $isRequester = $project->requester_id === auth()->id();
    $stageDates = $project->stageLog->groupBy('stage_key')->map(fn ($rows) => $rows->first()->entered_at);
@endphp

{{-- Status, requester, stages --}}
<div class="card">
    <div class="flex flex-wrap items-center gap-x-4 gap-y-2">
        @include('partials.request-status', ['status' => $status])
        <span class="text-sm text-muted">{{ $def->name() }} · {{ __('ui.request.by', ['name' => $project->requester?->name ?? '—', 'date' => local_dt($project->created_at)]) }}</span>
        @if ($project->decision)
            <span class="tag {{ ($def->decision($project->decision)['rejects'] ?? false) ? 'bg-bad/15 text-bad' : 'bg-ok/15 text-ok' }}">{{ __('ui.request.decision') }}: {{ loc($def->decision($project->decision)['label'] ?? $project->decision) }}</span>
        @endif
        <a href="{{ route('requests.record', $project) }}" class="btn btn-sm ms-auto">{!! icon_svg('file-text', 'size-4') !!}{{ __('ui.request.record_pdf') }}</a>
    </div>
    @if ($project->decision_note)<p class="prose-app mt-2 text-sm text-muted">{{ $project->decision_note }}</p>@endif

    <ol class="mt-5 grid grid-cols-2 gap-x-2 gap-y-3 sm:grid-cols-4 lg:grid-cols-[repeat(var(--n),minmax(0,1fr))]" style="--n: {{ count($def->stages()) }}">
        @foreach ($def->stages() as $i => $s)
            @php($done = $i < $at || $status === 'done')
            @php($current = $i === $at && $open)
            <li class="min-w-0">
                @if ($steer && ! $current)
                    <form method="POST" action="{{ route('requests.stage', $project) }}" onsubmit="return confirm(@js(__('ui.request.confirm_stage', ['stage' => loc($s['name'])])))">
                        @csrf<input type="hidden" name="stage" value="{{ $s['key'] }}">
                        <button class="block w-full text-start" title="{{ __('ui.request.go_to_stage') }}">
                @endif
                <i @class(['mb-1.5 block h-2 rounded-full', 'bg-header dark:bg-muted' => $done, 'bg-brand' => $current, 'bg-line' => ! $done && ! $current])></i>
                <span @class(['block text-[12px] leading-tight', 'font-extrabold text-ink' => $current, 'text-muted' => ! $current])>{{ $i + 1 }}. {{ loc($s['name']) }}</span>
                @if ($stageDates->has($s['key']))<span class="block text-[11px] text-muted tabular-nums">{{ local_dt($stageDates[$s['key']], 'd/m') }}</span>@endif
                @if ($steer && ! $current)</button></form>@endif
            </li>
        @endforeach
    </ol>
    @if ($ref = loc($def->stage($project->stage_key)['ref'] ?? null))
        <p class="mt-3 text-sm text-muted">{!! icon_svg('book-open', 'inline size-4 align-[-3px]') !!} {{ $ref }}</p>
    @endif
</div>

{{-- Waiting for the requester --}}
@if ($status === 'info')
    <div class="card mt-4 border-warn/50">
        <h3 class="flex items-center gap-2 text-base text-warn">{!! icon_svg('message-circle-question', 'size-5') !!}{{ __('ui.request.waiting_info') }}</h3>
        <p class="prose-app mt-2">{{ $project->info_request }}</p>
        @if ($isRequester)
            <form method="POST" action="{{ route('requests.reply', $project) }}" class="mt-3">
                @csrf
                <textarea name="answer" required maxlength="10000" class="field min-h-24 py-2.5" placeholder="{{ __('ui.request.answer_placeholder') }}" aria-label="{{ __('ui.request.answer_placeholder') }}"></textarea>
                <button class="btn-primary btn-sm mt-2">{!! icon_svg('send', 'size-4') !!}{{ __('ui.request.send_answer') }}</button>
            </form>
        @endif
    </div>
@endif

<div class="mt-4 grid gap-4 lg:grid-cols-[minmax(0,1.1fr)_minmax(0,1fr)]">
    <div class="space-y-4">
        {{-- Coordinator: build the team / add departments --}}
        @if ($steer)
            <form method="POST" action="{{ route('requests.team', $project) }}" class="card space-y-3 {{ $status === 'new' ? 'bg-soft !border-transparent' : '' }}">
                @csrf
                <h3 class="text-lg">{{ $status === 'new' ? __('ui.request.team_title') : __('ui.request.team_edit') }}</h3>
                <p class="text-sm text-muted">{{ __('ui.request.team_lead') }}</p>
                <div class="divide-y divide-line rounded-xl border border-line bg-surface">
                    @foreach ($def->departments() as $d)
                        @php($dept = $request['departmentsByKey'][$d['key']] ?? null)
                        @continue(! $dept)
                        @php($in = in_array($d['key'], $request['teamKeys'], true))
                        <div class="grid items-center gap-2 px-3 py-2 sm:grid-cols-[minmax(0,1fr)_14rem]" x-data="{ on: @js($in || ($status === 'new' && $d['default'])) }">
                            <label class="flex cursor-pointer items-center gap-2.5">
                                @if ($in)
                                    <input type="checkbox" checked disabled class="size-4 accent-[var(--brand)]"><input type="hidden" name="departments[]" value="{{ $d['key'] }}">
                                @else
                                    <input type="checkbox" name="departments[]" value="{{ $d['key'] }}" x-model="on" class="size-4 accent-[var(--brand)]">
                                @endif
                                <span class="size-2.5 rounded-full" style="background: {{ $dept->color }}"></span>
                                <span class="font-semibold">{{ $dept->label() }}</span>
                                <span class="text-xs text-muted">{{ trans_choice('ui.request.default_tasks', count($d['tasks'])) }}</span>
                            </label>
                            @unless ($in)
                                <select name="assignee[{{ $d['key'] }}]" x-show="on" class="field min-h-9 text-sm" aria-label="{{ __('ui.request.responsible') }}">
                                    <option value="">{{ __('ui.request.responsible') }}: —</option>
                                    @foreach ($request['deptPeople'][$d['key']] ?? [] as $person)<option value="{{ $person['id'] }}">{{ $person['name'] }}</option>@endforeach
                                </select>
                            @else
                                <span class="text-sm text-ok">{!! icon_svg('check', 'inline size-4 align-[-3px]') !!} {{ __('ui.request.in_team') }}</span>
                            @endunless
                        </div>
                    @endforeach
                </div>
                <button class="btn-primary">{!! icon_svg('users-round', 'size-4') !!}{{ $status === 'new' ? __('ui.request.start') : __('ui.request.add_departments') }}</button>
            </form>
        @endif

        {{-- Coordinator: next stage, decision, question, close --}}
        @if ($steer && $status !== 'new')
            <div class="card space-y-4">
                @if ($next = $def->nextStage($project->stage_key))
                    <form method="POST" action="{{ route('requests.stage', $project) }}">
                        @csrf<input type="hidden" name="stage" value="{{ $next }}">
                        <button class="btn-dark w-full sm:w-auto">{{ __('ui.request.next_stage') }} → {{ loc($def->stage($next)['name']) }}</button>
                    </form>
                @else
                    <form method="POST" action="{{ route('requests.close', $project) }}" onsubmit="return confirm(@js(__('ui.request.confirm_done')))">
                        @csrf<input type="hidden" name="status" value="done">
                        <button class="btn-primary">{!! icon_svg('circle-check', 'size-4') !!}{{ __('ui.request.complete') }}</button>
                    </form>
                @endif
                <form method="POST" action="{{ route('requests.decision', $project) }}" class="border-t border-line pt-4" x-data="{ d: @js($project->decision) }">
                    @csrf
                    <span class="label">{{ __('ui.request.decision') }}</span>
                    <div class="flex flex-wrap gap-2">
                        @foreach ($def->decisions() as $dec)
                            <label class="cursor-pointer"><input type="radio" name="decision" value="{{ $dec['key'] }}" x-model="d" class="peer sr-only">
                                <span class="chip peer-checked:border-header peer-checked:bg-header peer-checked:text-white dark:peer-checked:border-brand dark:peer-checked:bg-brand dark:peer-checked:text-on-brand">{{ loc($dec['label']) }}</span></label>
                        @endforeach
                    </div>
                    <textarea name="note" rows="2" class="field mt-2 py-2" placeholder="{{ __('ui.request.decision_note') }}" aria-label="{{ __('ui.request.decision_note') }}">{{ $project->decision_note }}</textarea>
                    <button class="btn btn-sm mt-2" :disabled="!d">{{ __('ui.request.save_decision') }}</button>
                </form>
            </div>
        @endif

        @if ($steer)
            <details class="card">
                <summary class="cursor-pointer font-bold">{{ __('ui.request.more_actions') }}</summary>
                <form method="POST" action="{{ route('requests.info', $project) }}" class="mt-3">
                    @csrf
                    <label class="label" for="question">{{ __('ui.request.ask_info') }}</label>
                    <textarea id="question" name="question" required rows="3" class="field py-2" placeholder="{{ __('ui.request.ask_placeholder') }}"></textarea>
                    <button class="btn btn-sm mt-2">{!! icon_svg('message-circle-question', 'size-4') !!}{{ __('ui.request.ask_send') }}</button>
                </form>
                <form method="POST" action="{{ route('requests.close', $project) }}" class="mt-4 border-t border-line pt-4" onsubmit="return confirm(@js(__('ui.request.confirm_reject')))">
                    @csrf<input type="hidden" name="status" value="rejected">
                    <label class="label" for="reject_note">{{ __('ui.request.reject') }}</label>
                    <textarea id="reject_note" name="note" rows="2" class="field py-2" placeholder="{{ __('ui.request.reject_placeholder') }}"></textarea>
                    <button class="btn-danger btn-sm mt-2">{{ __('ui.request.reject') }}</button>
                </form>
            </details>
        @endif

        @if ($request['myTasks']->isNotEmpty())
            <div class="card">
                <h3 class="text-base">{{ __('ui.request.your_tasks') }}</h3>
                @foreach ($request['myTasks'] as $t)
                    @php($t->setRelation('project', $project))
                    @include('partials.task-row', ['task' => $t])
                @endforeach
            </div>
        @endif
    </div>

    {{-- The answers this person may see --}}
    <div class="card">
        <h3 class="text-lg">{{ __('ui.request.data_title') }}</h3>
        @unless ($project->seesAllRequestData(auth()->user()))
            <p class="hint">{{ __('ui.request.data_filtered') }}</p>
        @endunless
        @forelse ($request['sections'] as $section)
            <h4 class="mt-4 text-sm text-muted">{{ $section['name'] }}</h4>
            <dl class="mt-1 grid gap-x-4 gap-y-1.5 text-[15px] sm:grid-cols-[minmax(0,12rem)_minmax(0,1fr)]">
                @foreach ($section['rows'] as $row)
                    <dt class="text-muted">{{ $row['label'] }}@if ($row['private']) <span title="{{ __('ui.request.private') }}">{!! icon_svg('lock', 'inline size-3 align-[-1px]') !!}</span>@endif</dt>
                    <dd class="prose-app mb-1 sm:mb-0">{{ $row['value'] }}</dd>
                @endforeach
            </dl>
        @empty
            <p class="mt-3 text-muted">{{ __('ui.request.no_data') }}</p>
        @endforelse
    </div>
</div>
