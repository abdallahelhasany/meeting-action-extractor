@extends('layouts.app')
@section('title', '419')
@section('content')
<div class="error-page card">
    <div class="code">419</div>
    <h1>This page expired. Go back and try again.</h1>
    <p>If this keeps happening, head back to your meetings.</p>
    <a class="btn" href="{{ url('/') }}">Back to meetings</a>
</div>
@endsection
