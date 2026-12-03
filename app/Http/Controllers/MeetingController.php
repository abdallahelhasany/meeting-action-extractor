<?php

namespace App\Http\Controllers;

use App\Actions\AnalyzeMeeting;
use App\Actions\CreateMeeting;
use App\Analysis\AnalyzerException;
use App\Enums\ItemKind;
use App\Http\Requests\StoreMeetingRequest;
use App\Models\Meeting;
use App\Services\MeetingSummary;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class MeetingController extends Controller
{
    public function index(Request $request)
    {
        $meetings = $request->user()->meetings()
            ->withCount([
                'items as actions_count' => fn ($q) => $q->where('kind', ItemKind::Action->value),
                'items as decisions_count' => fn ($q) => $q->where('kind', ItemKind::Decision->value),
                'items as questions_count' => fn ($q) => $q->where('kind', ItemKind::Question->value),
            ])
            ->orderByDesc('meeting_date')->orderByDesc('id')
            ->paginate(15);

        return view('meetings.index', compact('meetings'));
    }

    public function create()
    {
        return view('meetings.create', ['today' => now()->toDateString()]);
    }

    public function store(StoreMeetingRequest $request, CreateMeeting $create): RedirectResponse
    {
        [$meeting, $error] = $create->handle($request->user(), [
            'title' => $request->validated('title'),
            'meeting_date' => $request->validated('meeting_date'),
            'participants' => $request->validated('participants'),
            'transcript' => $request->transcriptText(),
            'source_name' => $request->file('transcript_file')?->getClientOriginalName(),
        ]);

        $redirect = redirect()->route('meetings.show', $meeting);

        return $error === null
            ? $redirect->with('status', 'Transcript analyzed.')
            : $redirect->with('error', 'The transcript was saved but could not be analyzed: '.$error);
    }

    public function show(Meeting $meeting, MeetingSummary $summary)
    {
        Gate::authorize('view', $meeting);

        $lines = $meeting->lines()->get();
        $items = $meeting->items()->get();

        return view('meetings.show', [
            'meeting' => $meeting,
            'lines' => $lines,
            'linesByNumber' => $lines->keyBy('number'),
            'grouped' => collect(ItemKind::cases())->mapWithKeys(fn (ItemKind $k) => [
                $k->value => $items->where('kind', $k)
                    ->sortBy(fn ($i) => [$i->source_line ?? PHP_INT_MAX, $i->id])->values(),
            ]),
            'removed' => $meeting->items()->onlyTrashed()->orderBy('source_line')->get(),
            'summary' => $summary->for($meeting),
            'itemLines' => $items->pluck('source_line')->filter()->unique()->flip(),
            'participantNames' => collect($meeting->participants ?? [])
                ->merge($lines->pluck('speaker')->filter())->unique()->values(),
        ]);
    }

    public function analyze(Meeting $meeting, AnalyzeMeeting $analyze): RedirectResponse
    {
        Gate::authorize('update', $meeting);

        try {
            $analyze->handle($meeting);
        } catch (AnalyzerException $e) {
            return back()->with('error', 'Analysis failed: '.$e->getMessage());
        }

        return back()->with('status', 'Analysis re-run. Edited, added and removed items were left as they were.');
    }

    public function destroy(Meeting $meeting): RedirectResponse
    {
        Gate::authorize('delete', $meeting);
        $meeting->delete();

        return redirect()->route('meetings.index')->with('status', 'Meeting deleted.');
    }
}
