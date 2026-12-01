<nav aria-label="{{ config('theme.sidebar.label') }}">
    @foreach (config('theme.navigation') as $item)
        @if (Route::has($item['route']) && (empty($item['admin']) || ($actor->isAdmin() && $firm)))
            <a href="{{ route($item['route']) }}"
                @if (request()->routeIs(str_replace('.index', '.*', $item['route']))) aria-current="page" @endif>
                <x-theme::icon :name="$item['icon']" /><span>{{ $item['label'] }}</span>
            </a>
        @endif
    @endforeach
</nav>
