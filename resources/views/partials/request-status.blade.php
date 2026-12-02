@php($colors = ['new' => 'bg-brand text-on-brand', 'active' => 'bg-ok/15 text-ok', 'info' => 'bg-warn/15 text-warn', 'rejected' => 'bg-bad/15 text-bad', 'done' => 'bg-header text-white dark:bg-soft dark:text-ink'])
<span class="tag {{ $colors[$status] ?? '' }}">{{ __('ui.request.statuses.'.$status) }}</span>
