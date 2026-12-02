{{-- One text in both languages. $m: Alpine expression of a {el, en} object; $label; optional $area, $input (extra @input), $required --}}
<div>
    <span class="label">{{ $label }}@if ($required ?? false) <span class="text-brand">*</span>@endif</span>
    <div class="grid gap-2 sm:grid-cols-2">
        @foreach (['el' => 'ΕΛ', 'en' => 'EN'] as $lang => $tag)
            <label class="relative block">
                <span class="pointer-events-none absolute top-2.5 right-3 text-[11px] font-extrabold text-muted">{{ $tag }}</span>
                @if ($area ?? false)
                    <textarea x-model="{{ $m }}.{{ $lang }}" rows="2" class="field min-h-20 py-2 pe-10 text-[15px]" aria-label="{{ $label }} ({{ $tag }})" @if (isset($input)) @input="{{ $input }}" @endif></textarea>
                @else
                    <input x-model="{{ $m }}.{{ $lang }}" class="field pe-10 text-[15px]" aria-label="{{ $label }} ({{ $tag }})" maxlength="255" @if (isset($input)) @input="{{ $input }}" @endif>
                @endif
            </label>
        @endforeach
    </div>
</div>
