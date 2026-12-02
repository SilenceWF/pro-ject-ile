<ul class="mt-2 divide-y divide-line">
    @forelse ($files as $f)
        <li class="flex items-center gap-3 py-2">
            <span class="text-muted">{!! icon_svg($f->isImage() ? 'image' : ($f->mime === 'application/pdf' ? 'file-text' : 'paperclip'), 'size-5') !!}</span>
            <span class="min-w-0 flex-1">
                <a href="{{ route('attachments.show', [$f, 'inline' => 1]) }}" target="_blank" rel="noopener" class="block truncate font-semibold hover:underline">{{ $f->original_name }}</a>
                <span class="text-[13px] text-muted">{{ $f->humanSize() }} · {{ $f->user?->name }} · {{ local_dt($f->created_at) }}</span>
            </span>
            <a href="{{ route('attachments.show', $f) }}" class="icon-btn" title="{{ __('ui.attachments.download') }}" aria-label="{{ __('ui.attachments.download') }}">{!! icon_svg('download', 'size-4') !!}</a>
            @if ($f->user_id === auth()->id() || $f->project->canManage(auth()->user()))
                <form method="POST" action="{{ route('attachments.destroy', $f) }}" onsubmit="return confirm(@js(__('ui.attachments.confirm_delete')))">
                    @csrf @method('DELETE')
                    <button class="icon-btn hover:!text-bad" title="{{ __('ui.delete') }}" aria-label="{{ __('ui.delete') }}">{!! icon_svg('trash-2', 'size-4') !!}</button>
                </form>
            @endif
        </li>
    @empty
        <li class="py-2 text-sm text-muted">{{ __('ui.attachments.none') }}</li>
    @endforelse
</ul>
@if ($action)
    <form method="POST" action="{{ $action }}" enctype="multipart/form-data" class="mt-3" x-data="{ n: 0 }">
        @csrf
        <label class="flex cursor-pointer flex-col items-center justify-center gap-1 rounded-xl border border-dashed border-line px-4 py-5 text-center text-sm text-muted hover:border-brand">
            {!! icon_svg('upload', 'size-5') !!}
            <span x-text="n ? @js(__('ui.attachments.selected')).replace(':count', n) : @js(__('ui.attachments.choose'))"></span>
            <input type="file" name="files[]" multiple class="sr-only" @change="n = $event.target.files.length">
        </label>
        <div class="mt-2 flex items-center justify-between gap-2">
            <span class="text-xs text-muted">{{ __('ui.attachments.limits', ['mb' => (int) round(config('portal.attachments.max_kb') / 1024)]) }}</span>
            <button class="btn btn-sm" x-show="n" x-cloak>{{ __('ui.attachments.upload') }}</button>
        </div>
    </form>
@endif
