@extends('layouts.app')
@section('title', '500')
@section('content')
<div class="error-page card">
    <div class="code">500</div>
    <h1>Something went wrong on our side.</h1>
    <p>If this keeps happening, head back to your meetings.</p>
    <a class="btn" href="{{ url('/') }}">Back to meetings</a>
</div>
@endsection
