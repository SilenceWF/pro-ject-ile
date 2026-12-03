{{-- Progress through a request's stages. Expects $p (project with processVersion). --}}
@php($d = $p->definition())
@php($at = $d->stageIndex($p->stage_key))
@php($closed = in_array($p->request_status, ['done', 'rejected'], true))
@php($openKeys = $p->openStages->pluck('stage_key')->all() ?: [$p->stage_key])
<div class="rail mt-3" aria-hidden="true">
    @foreach ($d->stages() as $i => $s)
        <i @class(['d' => $i < $at || ($closed && $p->request_status === 'done'), 'c' => in_array($s['key'], $openKeys, true) && ! $closed])></i>
    @endforeach
</div>
<div class="mt-1 text-[13px] text-muted">
    @if ($p->request_status === 'new'){{ __('ui.request.waiting_coordinator') }}
    @elseif ($p->request_status === 'rejected'){{ __('ui.request.statuses.rejected') }}
    @elseif ($p->request_status === 'done'){{ __('ui.request.statuses.done') }}
    @else{{ __('ui.request.stage_of', ['n' => $at + 1, 'total' => count($d->stages()), 'stage' => $p->stageNames()]) }}@endif
</div>
