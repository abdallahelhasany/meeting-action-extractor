@extends('layouts.app')
@section('title', 'Sign in')
@section('content')
<div class="auth card">
    <h1>Sign in</h1>
    <form method="post" action="{{ url('/login') }}">
        @csrf
        <div class="field">
            <label for="email">Email</label>
            <input id="email" type="email" name="email" value="{{ old('email') }}" required autofocus>
            @error('email')<div class="error">{{ $message }}</div>@enderror
        </div>
        <div class="field">
            <label for="password">Password</label>
            <input id="password" type="password" name="password" required>
            @error('password')<div class="error">{{ $message }}</div>@enderror
        </div>
        <div class="checkbox">
            <input id="remember" type="checkbox" name="remember" value="1">
            <label for="remember">Keep me signed in</label>
        </div>
        <button class="btn" type="submit">Sign in</button>
    </form>
        <p class="demo-note">
            <strong>Demo accounts</strong><br>
            demo@example.com<br>
            Password: <span class="pw">password</span>
        </p>
    <p class="meta" style="margin-top:18px">No account yet? <a href="{{ route('register') }}">Create one</a>.</p>
</div>
@endsection
