@extends('layouts.app')
@section('title', '503')
@section('content')
<div class="error-page card">
    <div class="code">503</div>
    <h1>The app is briefly unavailable. Try again shortly.</h1>
    <p>If this keeps happening, head back to your meetings.</p>
    <a class="btn" href="{{ url('/') }}">Back to meetings</a>
</div>
@endsection
