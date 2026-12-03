{{-- One level of the page tree. Expects $nodes, $parent (id or null), $space, $current. --}}
<ul data-pages data-parent="{{ $parent }}" @class(['space-y-0.5', 'ms-4 border-s border-line ps-1.5' => $parent, 'min-h-6' => ! $parent, 'min-h-1' => $parent])>
    @foreach ($nodes as $n)
        <li data-page="{{ $n['id'] }}" data-slug="{{ $n['slug'] }}">
            <div @class(['group flex items-center gap-1 rounded-lg pe-1', 'bg-brand/12 font-bold text-ink' => $current?->id === $n['id'], 'hover:bg-soft' => $current?->id !== $n['id']])>
                @if ($canWrite)<span data-handle class="cursor-grab touch-none ps-1 text-muted opacity-40 group-hover:opacity-100" title="{{ __('wiki.drag') }}">{!! icon_svg('grip-vertical', 'size-3.5') !!}</span>@endif
                <a href="{{ route('wiki.page', [$space, $n['slug']]) }}" class="block min-w-0 flex-1 truncate px-1.5 py-1.5 text-[15px]" @if ($current?->id === $n['id']) aria-current="page" @endif>{{ $n['title'] }}</a>
            </div>
            @include('wiki.partials.tree', ['nodes' => $n['children'], 'parent' => $n['id']])
        </li>
    @endforeach
</ul>
