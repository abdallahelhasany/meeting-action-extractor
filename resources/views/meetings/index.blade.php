@extends('layouts.app')
@section('title', 'Meetings')
@section('content')
<div class="page-head">
    <div>
        <h1>Meetings</h1>
        <div class="meta">Paste a transcript and get the action items, decisions and open questions, each tied to its source line.</div>
    </div>
    <a class="btn" href="{{ route('meetings.create') }}">New transcript</a>
</div>

@if ($meetings->isEmpty())
    <div class="empty">
        <h2>No meetings yet</h2>
        <p>Add a transcript to extract its tasks, owners and due dates.</p>
        <a class="btn" href="{{ route('meetings.create') }}">Add a transcript</a>
    </div>
@else
    <div class="card" style="padding:12px 12px 4px">
        <table>
            <thead>
                <tr>
                    <th>Meeting</th>
                    <th>Date</th>
                    <th class="num">Actions</th>
                    <th class="num">Decisions</th>
                    <th class="num">Open questions</th>
                    <th>Status</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($meetings as $meeting)
                    <tr>
                        <td><a href="{{ route('meetings.show', $meeting) }}"><strong>{{ $meeting->title }}</strong></a></td>
                        <td class="meta">{{ $meeting->meeting_date->format('D, j M Y') }}</td>
                        <td class="num">{{ $meeting->actions_count }}</td>
                        <td class="num">{{ $meeting->decisions_count }}</td>
                        <td class="num">{{ $meeting->questions_count }}</td>
                        <td>
                            @if ($meeting->analysis_status === 'done')
                                <span class="badge badge-ok">Analyzed</span>
                            @elseif ($meeting->analysis_status === 'failed')
                                <span class="badge badge-danger">Analysis failed</span>
                            @else
                                <span class="badge">Pending</span>
                            @endif
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
    <div class="pager">{{ $meetings->links('partials.pager') }}</div>
@endif
@endsection
