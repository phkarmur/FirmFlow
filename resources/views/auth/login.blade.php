@extends('layouts.guest')
@section('title', 'Sign in')
@section('content')
    <form class="auth-form" method="post" action="{{ route('auth.login') }}">
        @csrf
        <x-forms.input label="Email address" name="email" type="email" value="" autocomplete="username" required autofocus />
        <x-forms.input label="Password" name="password" type="password" autocomplete="current-password" required />
        <x-button>Sign in</x-button>
        <a href="{{ route('auth.reset.request.form') }}">Forgot password?</a>
    </form>
@endsection
