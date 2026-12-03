@extends('layouts.app')
@section('title', '429')
@section('content')
<div class="error-page card">
    <div class="code">429</div>
    <h1>Too many attempts. Wait a moment and try again.</h1>
    <p>If this keeps happening, head back to your meetings.</p>
    <a class="btn" href="{{ url('/') }}">Back to meetings</a>
</div>
@endsection
