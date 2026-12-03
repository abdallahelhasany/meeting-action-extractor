@extends('layouts.app')
@section('title', $meeting->title)
@section('content')
@php use App\Enums\ItemKind; @endphp

<div class="page-head">
    <div>
        <h1 dir="auto">{{ $meeting->title }}</h1>
        <div class="meta">
            {{ $meeting->meeting_date->format('l, j F Y') }}
            @if ($meeting->analyzer) &middot; analyzed by <strong>{{ $meeting->analyzer }}</strong> @endif
            @if ($meeting->source_name) &middot; {{ $meeting->source_name }} @endif
        </div>
    </div>
    <div class="actions">
        <a class="btn btn-secondary" href="{{ route('meetings.export.csv', $meeting) }}">Export CSV</a>
        <a class="btn btn-secondary" href="{{ route('meetings.export.md', $meeting) }}">Export Markdown</a>
        <form method="post" action="{{ route('meetings.analyze', $meeting) }}">
            @csrf
            <button class="btn btn-secondary" type="submit">Re-run analysis</button>
        </form>
        <form method="post" action="{{ route('meetings.destroy', $meeting) }}" onsubmit="return confirm('Delete this meeting, its transcript and all its items?')">
            @csrf
            @method('DELETE')
            <button class="btn btn-quiet btn-danger" type="submit">Delete</button>
        </form>
    </div>
</div>

@if ($errors->any())
    <div class="flash flash-error" role="alert">
        @foreach ($errors->all() as $message)<div>{{ $message }}</div>@endforeach
    </div>
@endif

@if ($meeting->analysis_status === 'failed')
    <div class="flash flash-error" role="alert">Analysis failed: {{ $meeting->analysis_error }} The transcript is saved. Fix the cause and re-run the analysis.</div>
@endif

<div class="summary">
    <div class="card card-tight stat">
        <div class="num">{{ $summary['actions'] }}</div>
        <div class="label">Action items</div>
        <div class="owners">
            @forelse ($summary['byOwner'] as $owner => $count)
                <span class="badge {{ $owner === \App\Services\MeetingSummary::UNASSIGNED ? 'badge-warn' : 'badge-brand' }}"><span dir="auto">{{ $owner }}</span> {{ $count }}</span>
            @empty
                <span class="meta">No owners yet</span>
            @endforelse
        </div>
    </div>
    <div class="card card-tight stat">
        <div class="num">{{ $summary['decisions'] }}</div>
        <div class="label">Decisions</div>
    </div>
    <div class="card card-tight stat">
        <div class="num">{{ $summary['questions'] }}</div>
        <div class="label">Open questions</div>
    </div>
    <div class="card card-tight stat">
        @if ($summary['nearestDue'])
            <div class="num" style="font-size:22px">{{ $summary['nearestDue']->due_date->format('D, j M') }}</div>
            <div class="label">Nearest due date</div>
            <div class="meta" dir="auto" style="margin-top:6px">{{ \Illuminate\Support\Str::limit($summary['nearestDue']->text, 60) }}</div>
        @else
            <div class="num" style="font-size:22px">None</div>
            <div class="label">Nearest due date</div>
        @endif
    </div>
</div>

<datalist id="people">
    @foreach ($participantNames as $name)<option value="{{ $name }}">@endforeach
</datalist>

<div class="layout">
    <div>
        @foreach (ItemKind::cases() as $kind)
            <section class="section" id="{{ $kind->value }}s">
                <div class="section-head">
                    <h2>{{ $kind->label() }} <span class="meta">({{ $grouped[$kind->value]->count() }})</span></h2>
                </div>
                @forelse ($grouped[$kind->value] as $item)
                    @include('partials.item', ['item' => $item])
                @empty
                    <div class="empty" style="padding:20px">Nothing extracted here.</div>
                @endforelse
            </section>
        @endforeach

        <section class="section">
            <details>
                <summary>Add an item the extractor missed</summary>
                <form class="card" style="margin-top:12px" method="post" action="{{ route('items.store', $meeting) }}">
                    @csrf
                    <div class="grid-2">
                        <div class="field">
                            <label for="new-kind">Type</label>
                            <select id="new-kind" name="kind">
                                @foreach (ItemKind::cases() as $kind)
                                    <option value="{{ $kind->value }}" @selected(old('kind') === $kind->value)>{{ $kind->singular() }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="field">
                            <label for="new-line">Source line (optional)</label>
                            <input id="new-line" type="text" name="source_line" value="{{ old('source_line') }}" inputmode="numeric" placeholder="e.g. 14">
                        </div>
                    </div>
                    <div class="field">
                        <label for="new-text">Text</label>
                        <textarea id="new-text" name="text" dir="auto" style="min-height:70px" required>{{ old('text') }}</textarea>
                    </div>
                    <div class="grid-2">
                        <div class="field">
                            <label for="new-owner">Owner (actions)</label>
                            <input id="new-owner" type="text" name="owner" list="people" value="{{ old('owner') }}">
                        </div>
                        <div class="field">
                            <label for="new-due">Due date (actions)</label>
                            <input id="new-due" type="date" name="due_date" value="{{ old('due_date') }}">
                        </div>
                    </div>
                    <button class="btn" type="submit">Add item</button>
                </form>
            </details>
        </section>

        @if ($removed->isNotEmpty())
            <section class="section removed">
                <details>
                    <summary>Removed items ({{ $removed->count() }})</summary>
                    <div style="margin-top:12px">
                        @foreach ($removed as $item)
                            <div class="item">
                                <p class="item-text" dir="auto">{{ $item->text }}</p>
                                <div class="meta">{{ $item->kind->singular() }}@if ($item->source_line), line {{ $item->source_line }}@endif</div>
                                <form method="post" action="{{ route('items.restore', $item) }}" style="margin-top:8px">
                                    @csrf
                                    <button class="btn btn-secondary btn-sm" type="submit">Restore</button>
                                </form>
                            </div>
                        @endforeach
                    </div>
                </details>
            </section>
        @endif
    </div>

    <aside class="card sticky" aria-label="Transcript">
        <h2>Transcript</h2>
        <div class="meta">{{ $lines->count() }} lines. Highlighted lines have an item.</div>
        <ol class="transcript-lines">
            @foreach ($lines as $line)
                <li class="tline {{ $itemLines->has($line->number) ? 'hit' : '' }}" id="line-{{ $line->number }}">
                    <span class="no">{{ $line->number }}</span>
                    <span dir="auto">
                        @if ($line->speaker)<span class="speaker">{{ $line->speaker }}:</span>@endif
                        {{ $line->text }}
                    </span>
                </li>
            @endforeach
        </ol>
    </aside>
</div>
@endsection
