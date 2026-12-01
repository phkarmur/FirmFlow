@extends('layouts.guest')
@section('title', 'Change password')
@section('content')
    <form class="auth-form" method="post" action="{{ route('auth.change') }}">
        @csrf
        <label>Current password
            <input type="password" name="current_password" autocomplete="current-password" required autofocus>
        </label>
        <label>New password
            <input type="password" name="new_password" autocomplete="new-password" minlength="10" required>
        </label>
        <button type="submit">Change password</button>
    </form>
    <form class="auth-form auth-secondary" method="post" action="{{ route('auth.logout') }}">
        @csrf
        <button type="submit">Sign out</button>
    </form>
@endsection
