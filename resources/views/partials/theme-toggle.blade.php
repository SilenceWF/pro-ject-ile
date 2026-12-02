{{-- Cycles system → light → dark. Saved on the account (when signed in) and in this browser. --}}
<button type="button" x-data="themeToggle(@js(route('theme')), @js((bool) auth()->user()))" @click="cycle()"
    class="inline-flex size-9 items-center justify-center rounded-xl bg-white/10 hover:bg-white/20 {{ $class ?? '' }}"
    :title="labels[pref]" :aria-label="labels[pref]"
    data-labels='@json(['system' => __('ui.theme.system'), 'light' => __('ui.theme.light'), 'dark' => __('ui.theme.dark')])'>
    <span x-show="pref === 'system'">{!! icon_svg('monitor', 'size-[18px]') !!}</span>
    <span x-show="pref === 'light'" x-cloak>{!! icon_svg('sun', 'size-[18px]') !!}</span>
    <span x-show="pref === 'dark'" x-cloak>{!! icon_svg('moon', 'size-[18px]') !!}</span>
</button>
