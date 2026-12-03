@extends('layouts.app')
@section('title', '404')
@section('content')
<div class="error-page card">
    <div class="code">404</div>
    <h1>We could not find that page.</h1>
    <p>If this keeps happening, head back to your meetings.</p>
    <a class="btn" href="{{ url('/') }}">Back to meetings</a>
</div>
@endsection
