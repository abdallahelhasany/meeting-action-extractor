<?php

namespace App\Actions;

use App\Analysis\AnalyzerException;
use App\Analysis\TranscriptParser;
use App\Models\Meeting;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class CreateMeeting
{
    public function __construct(
        private readonly TranscriptParser $parser,
        private readonly AnalyzeMeeting $analyze,
    ) {}

    /**
     * Stores the meeting and its parsed lines, then analyzes it. The meeting is kept
     * even when the analyzer fails, so a transcript is never lost to an outage.
     *
     * @param  array{title: string, meeting_date: string, participants?: ?string, transcript: string, source_name?: ?string}  $data
     * @return array{0: Meeting, 1: ?string} the meeting and an analyzer error message if analysis failed
     */
    public function handle(User $user, array $data): array
    {
        $lines = $this->parser->parse($data['transcript']);

        $meeting = DB::transaction(function () use ($user, $data, $lines) {
            $meeting = $user->meetings()->create([
                'title' => $data['title'],
                'meeting_date' => $data['meeting_date'],
                'participants' => $this->participants($data['participants'] ?? null),
                'source_name' => $data['source_name'] ?? null,
                'transcript' => $data['transcript'],
                'analysis_status' => 'pending',
            ]);

            foreach ($lines as $line) {
                $meeting->lines()->create([
                    'number' => $line->number,
                    'speaker' => $line->speaker,
                    'text' => $line->text,
                ]);
            }

            return $meeting;
        });

        try {
            $meeting = $this->analyze->handle($meeting);
            $error = null;
        } catch (AnalyzerException $e) {
            $meeting->refresh();
            $error = $e->getMessage();
        }

        return [$meeting, $error];
    }

    /** @return list<string> */
    private function participants(?string $raw): array
    {
        if ($raw === null) {
            return [];
        }

        $names = preg_split('/[,\x{060C};\n]+/u', $raw) ?: [];

        return array_values(array_unique(array_filter(array_map('trim', $names), fn ($n) => $n !== '')));
    }
}
