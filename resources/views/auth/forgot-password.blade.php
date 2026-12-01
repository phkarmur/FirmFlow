@extends('layouts.guest')
@section('title', 'Forgot password')
@section('content')
    <form class="auth-form" method="post" action="{{ route('auth.reset.request') }}">
        @csrf
        <label>Email address
            <input type="email" name="email" autocomplete="email" required autofocus>
        </label>
        <button type="submit">Send reset link</button>
        <a href="{{ route('login') }}">Back to sign in</a>
    </form>
@endsection
