@if (count(ui_locales()) > 1)
    <form method="POST" action="{{ route('locale') }}" class="flex items-center rounded-xl bg-white/10 p-1 text-xs font-bold {{ $class ?? '' }}">
        @csrf
        @foreach (ui_locales() as $l)
            <button name="locale" value="{{ $l }}" @class(['rounded-lg px-2 py-1 uppercase', 'bg-white text-[#1d1520]' => app()->getLocale() === $l, 'opacity-70 hover:opacity-100' => app()->getLocale() !== $l])
                aria-label="{{ $l === 'el' ? 'Ελληνικά' : 'English' }}">{{ $l }}</button>
        @endforeach
    </form>
@endif
