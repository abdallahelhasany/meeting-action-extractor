<?php

namespace App\Analysis\Contracts;

use App\Analysis\AnalyzedItem;
use App\Analysis\AnalyzerException;
use App\Analysis\TranscriptLine;
use Carbon\CarbonImmutable;

interface TranscriptAnalyzer
{
    /**
     * Extract action items, decisions and open questions from a transcript.
     *
     * @param  list<TranscriptLine>  $lines  parsed transcript lines (numbers are the original line numbers)
     * @param  list<string>  $participants  names of the people in the meeting, may be empty
     * @return list<AnalyzedItem>
     *
     * @throws AnalyzerException when the analysis cannot be completed
     */
    public function analyze(array $lines, CarbonImmutable $meetingDate, array $participants): array;

    /** Short stable identifier stored with each meeting, e.g. "local-rules". */
    public function name(): string;
}
