<div class="mt-2 space-y-3">
    @forelse ($comments as $c)
        <div class="flex gap-3">
            <span class="avatar mt-0.5">{{ $c->user?->initials() ?? '?' }}</span>
            <div class="min-w-0 flex-1 rounded-xl bg-soft px-3.5 py-2.5">
                <div class="flex items-center justify-between gap-2 text-[13px]">
                    <span class="font-bold">{{ $c->user?->name ?? '—' }} <span class="font-normal text-muted">· {{ local_dt($c->created_at) }}</span></span>
                    @if ($c->user_id === auth()->id() || auth()->user()->isAdmin())
                        <form method="POST" action="{{ route('comments.destroy', $c) }}" onsubmit="return confirm(@js(__('ui.comments.confirm_delete')))">
                            @csrf @method('DELETE')
                            <button class="text-muted hover:text-bad" title="{{ __('ui.delete') }}" aria-label="{{ __('ui.delete') }}">{!! icon_svg('trash-2', 'size-3.5') !!}</button>
                        </form>
                    @endif
                </div>
                <div class="prose-app mt-1">{{ $c->body }}</div>
            </div>
        </div>
    @empty
        <p class="text-sm text-muted">{{ __('ui.comments.none') }}</p>
    @endforelse
</div>
@if ($action)
    <form method="POST" action="{{ $action }}" class="mt-3">
        @csrf
        <textarea name="body" class="field min-h-20 py-2.5" required maxlength="10000" placeholder="{{ __('ui.comments.placeholder') }}" aria-label="{{ __('ui.comments.placeholder') }}"></textarea>
        <div class="mt-2 flex items-center justify-between gap-2">
            <span class="text-xs text-muted">{{ __('ui.comments.mention_hint') }}</span>
            <button class="btn-dark btn-sm">{{ __('ui.comments.send') }}</button>
        </div>
    </form>
@endif
