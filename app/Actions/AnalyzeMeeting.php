<?php

namespace App\Actions;

use App\Analysis\AnalyzerException;
use App\Analysis\Contracts\TranscriptAnalyzer;
use App\Analysis\TranscriptLine;
use App\Models\ExtractedItem;
use App\Models\Meeting;
use Illuminate\Support\Facades\DB;

/**
 * Runs the configured analyzer over a stored meeting and replaces the untouched
 * extracted items with the new result. Items the user edited, added or removed are
 * never overwritten, and a removed item is not brought back by a second run.
 */
class AnalyzeMeeting
{
    public function __construct(private readonly TranscriptAnalyzer $analyzer) {}

    /** @throws AnalyzerException */
    public function handle(Meeting $meeting): Meeting
    {
        $lines = $meeting->lines()->get()
            ->map(fn ($l) => new TranscriptLine($l->number, $l->speaker, $l->text))
            ->all();

        try {
            $found = $this->analyzer->analyze($lines, $meeting->meeting_date, $meeting->participants ?? []);
        } catch (AnalyzerException $e) {
            $meeting->update(['analysis_status' => 'failed', 'analysis_error' => $e->getMessage()]);

            throw $e;
        }

        DB::transaction(function () use ($meeting, $found) {
            $meeting->items()
                ->where('origin', ExtractedItem::ORIGIN_EXTRACTED)
                ->where('is_edited', false)
                ->whereNull('deleted_at')
                ->forceDelete();

            $taken = $meeting->items()->withTrashed()->get(['kind', 'source_line'])
                ->mapWithKeys(fn ($i) => [$i->kind->value.':'.$i->source_line => true]);

            foreach ($found as $item) {
                if ($taken->has($item->kind->value.':'.$item->sourceLine)) {
                    continue;
                }

                $meeting->items()->create([
                    'kind' => $item->kind,
                    'text' => $item->text,
                    'owner' => $item->owner,
                    'due_date' => $item->dueDate?->toDateString(),
                    'due_phrase' => $item->duePhrase,
                    'source_line' => $item->sourceLine,
                    'origin' => ExtractedItem::ORIGIN_EXTRACTED,
                    'confidence' => $item->confidence,
                ]);
            }

            $meeting->update([
                'analyzer' => $this->analyzer->name(),
                'analysis_status' => 'done',
                'analysis_error' => null,
                'analyzed_at' => now(),
            ]);
        });

        return $meeting->refresh();
    }
}
