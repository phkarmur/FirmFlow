@if (!empty($breadcrumbs))
    <nav class="breadcrumbs" aria-label="Breadcrumb">
        <ol>
            @foreach ($breadcrumbs as $name => $route)
                <li @if ($loop->last) aria-current="page" @endif>
                    @if ($route)
                        <a href="{{ $route }}">{{ $name }}</a>
                    @else
                        {{ $name }}
                    @endif
                </li>
            @endforeach
        </ol>
    </nav>
@endif
