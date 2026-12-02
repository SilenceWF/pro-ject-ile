@php($colors = ['urgent' => 'bg-bad text-white', 'high' => 'bg-brand text-on-brand', 'normal' => '', 'low' => 'bg-soft text-muted'])
@if ($priority !== 'normal' || ! ($compact ?? false))
    <span class="tag {{ $colors[$priority] ?? '' }}" title="{{ __('ui.task.fields.priority') }}">
        @if ($priority === 'urgent'){!! icon_svg('flame', 'size-3') !!}@elseif ($priority === 'high'){!! icon_svg('arrow-up', 'size-3') !!}@elseif ($priority === 'low'){!! icon_svg('arrow-down', 'size-3') !!}@endif
        {{ __('ui.priority.'.$priority) }}
    </span>
@endif
