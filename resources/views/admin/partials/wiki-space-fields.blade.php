<div class="grid gap-3 sm:grid-cols-2">
    <div><label class="label" for="name_el">{{ __('wiki.admin.name') }} (ΕΛ) <span class="text-brand">*</span></label><input id="name_el" name="name_el" class="field" required maxlength="120" value="{{ old('name_el', $space?->name['el'] ?? '') }}" placeholder="{{ __('wiki.admin.name_placeholder') }}"></div>
    <div><label class="label" for="name_en">{{ __('wiki.admin.name') }} (EN)</label><input id="name_en" name="name_en" class="field" maxlength="120" value="{{ old('name_en', $space?->name['en'] ?? '') }}"></div>
</div>
@unless ($space)
    <div><label class="label" for="key">{{ __('wiki.admin.key') }}<span class="hint">{{ __('wiki.admin.key_hint') }}</span></label><input id="key" name="key" class="field font-mono" maxlength="40" pattern="[a-z0-9][a-z0-9_\-]*" value="{{ old('key') }}"></div>
@endunless
<div><label class="label" for="description">{{ __('wiki.admin.description') }}</label><textarea id="description" name="description" rows="2" class="field py-2" maxlength="1000">{{ old('description', $space?->description) }}</textarea></div>
<div class="flex flex-wrap items-end gap-4">
    <div><label class="label" for="color">{{ __('wiki.admin.color') }}</label><input id="color" name="color" type="color" class="h-11 w-16 cursor-pointer rounded-xl border border-line bg-surface p-1" value="{{ old('color', $space?->color ?? '#2563EB') }}"></div>
    <fieldset class="flex-1">
        <legend class="label">{{ __('wiki.admin.visibility') }}</legend>
        @foreach (\App\Models\WikiSpace::VISIBILITIES as $v)
            <label class="flex items-start gap-2 py-0.5"><input type="radio" name="visibility" value="{{ $v }}" class="mt-1 size-4 accent-[var(--brand)]" @checked(old('visibility', $space?->visibility ?? 'company') === $v)><span>{{ __('wiki.visibility.'.$v) }}<span class="block text-sm text-muted">{{ __('wiki.visibility_hint.'.$v) }}</span></span></label>
        @endforeach
    </fieldset>
</div>
@if ($errors->any())<ul class="rounded-xl bg-bad/10 p-3 text-sm text-bad">@foreach ($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul>@endif
