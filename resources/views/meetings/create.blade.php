@extends('layouts.app')
@section('title', 'New transcript')
@section('content')
<div class="page-head">
    <div>
        <h1>New transcript</h1>
        <div class="meta">Dates such as "by Friday" or "بكرة" are resolved against the meeting date you set here.</div>
    </div>
</div>

<form class="card" method="post" action="{{ route('meetings.store') }}" enctype="multipart/form-data">
    @csrf
    <div class="grid-2">
        <div class="field">
            <label for="title">Meeting title</label>
            <input id="title" type="text" name="title" value="{{ old('title') }}" maxlength="150" required>
            @error('title')<div class="error">{{ $message }}</div>@enderror
        </div>
        <div class="field">
            <label for="meeting_date">Meeting date</label>
            <input id="meeting_date" type="date" name="meeting_date" value="{{ old('meeting_date', $today) }}" required>
            @error('meeting_date')<div class="error">{{ $message }}</div>@enderror
        </div>
    </div>
    <div class="field">
        <label for="participants">Participants</label>
        <input id="participants" type="text" name="participants" value="{{ old('participants') }}" placeholder="Sara Ahmed, Omar, منى">
        <div class="hint">Optional, comma separated. Speaker labels in the transcript are picked up too.</div>
        @error('participants')<div class="error">{{ $message }}</div>@enderror
    </div>
    <div class="field">
        <label for="transcript">Transcript</label>
        <textarea id="transcript" class="transcript" name="transcript" dir="auto" placeholder="Sara: I'll send the budget by Friday.&#10;Omar: We decided to go with Stripe.">{{ old('transcript') }}</textarea>
        <div class="hint">One line per utterance, ideally as "Name: text". Timestamps in front of the name are fine.</div>
        @error('transcript')<div class="error">{{ $message }}</div>@enderror
    </div>
    <div class="field">
        <label for="transcript_file">Or upload a file</label>
        <input id="transcript_file" type="file" name="transcript_file" accept=".txt,.md,.vtt,.srt">
        <div class="hint">.txt, .md, .vtt or .srt, UTF-8, up to {{ config('extractor.max_transcript_kb') }} KB. Pasted text wins if both are given.</div>
        @error('transcript_file')<div class="error">{{ $message }}</div>@enderror
    </div>
    <button class="btn" type="submit">Extract tasks</button>
</form>
@endsection
