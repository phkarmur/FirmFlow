@if ($errors->any())
    <x-alert type="error">
        @foreach ($errors->all() as $error)
            <div>{{ $error }}</div>
        @endforeach
    </x-alert>
@endif
@if (session('status'))
    <x-alert>{{ session('status') }}</x-alert>
@endif
