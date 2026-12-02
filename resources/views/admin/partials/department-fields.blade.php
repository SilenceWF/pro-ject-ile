<div class="grid gap-3 sm:grid-cols-2">
    <div><label class="label">{{ __('admin.departments.name_el') }}</label><input class="field" name="name_el" value="{{ $d->name['el'] ?? '' }}" maxlength="80"></div>
    <div><label class="label">{{ __('admin.departments.name_en') }}</label><input class="field" name="name_en" value="{{ $d->name['en'] ?? '' }}" maxlength="80"></div>
    <div><label class="label">{{ __('admin.departments.key') }}</label><input class="field" name="key" value="{{ $d->key }}" maxlength="40" placeholder="rnd"><span class="hint">{{ __('admin.departments.key_hint') }}</span></div>
    <div class="flex gap-2">
        <div class="flex-1"><label class="label">{{ __('admin.departments.notify_email') }}</label><input class="field" type="email" name="notify_email" value="{{ $d->notify_email }}" placeholder="team@example.com"></div>
        <div><label class="label">{{ __('ui.statuses.color') }}</label><input type="color" name="color" value="{{ $d->color }}" class="h-11 w-14 cursor-pointer rounded-xl border border-line bg-surface"></div>
    </div>
</div>
<p class="hint">{{ __('admin.departments.notify_hint') }}</p>
