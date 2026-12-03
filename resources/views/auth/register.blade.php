@extends('layouts.app')
@section('title', 'Create account')
@section('content')
<div class="auth card">
    <h1>Create account</h1>
    <form method="post" action="{{ url('/register') }}">
        @csrf
        <div class="field">
            <label for="name">Name</label>
            <input id="name" type="text" name="name" value="{{ old('name') }}" required autofocus>
            @error('name')<div class="error">{{ $message }}</div>@enderror
        </div>
        <div class="field">
            <label for="email">Email</label>
            <input id="email" type="email" name="email" value="{{ old('email') }}" required>
            @error('email')<div class="error">{{ $message }}</div>@enderror
        </div>
        <div class="field">
            <label for="password">Password</label>
            <input id="password" type="password" name="password" required>
            @error('password')<div class="error">{{ $message }}</div>@enderror
        </div>
        <div class="field">
            <label for="password_confirmation">Confirm password</label>
            <input id="password_confirmation" type="password" name="password_confirmation" required>
        </div>
        <button class="btn" type="submit">Create account</button>
    </form>
    <p class="meta" style="margin-top:18px">Already registered? <a href="{{ route('login') }}">Sign in</a>.</p>
</div>
@endsection
