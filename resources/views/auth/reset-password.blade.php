@extends('layouts.guest')
@section('title', 'Reset password')
@section('content')
    <form class="auth-form" method="post" action="{{ route('auth.reset.confirm') }}">
        @csrf
        <input type="hidden" name="uid" value="{{ $uid }}">
        <input type="hidden" name="token" value="{{ $token }}">
        <label>New password
            <input type="password" name="new_password" autocomplete="new-password" minlength="10" required autofocus>
        </label>
        <button type="submit">Reset password</button>
        <a href="{{ route('login') }}">Back to sign in</a>
    </form>
@endsection
