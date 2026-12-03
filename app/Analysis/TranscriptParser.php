<?php

namespace App\Analysis;

/**
 * Splits raw transcript text into lines with an optional speaker label.
 *
 * Recognised shapes: "Sara: text", "[00:12:03] Sara: text", "(10:02) Sara: text",
 * "Sara (10:02): text", "- Sara: text", "**Sara:** text". WebVTT/SRT cue numbers,
 * time ranges and the WEBVTT header are skipped. Blank lines are skipped but line
 * numbers always refer to the original text, so a reference stays checkable
 * against the file the user pasted. A line without a label has no speaker.
 */
final class TranscriptParser
{
    /** Labels that introduce a note, not a person. */
    private const RESERVED = [
        'action', 'action item', 'action items', 'todo', 'to-do', 'task', 'decision', 'decisions',
        'note', 'notes', 'agenda', 'summary', 'question', 'open question', 'meeting', 'date', 'time',
        'attendees', 'participants', 'title', 'topic', 'subject', 'next steps', 'follow up', 'follow-up',
        'قرار', 'مهمة', 'مهمه', 'ملاحظات', 'ملاحظة', 'الحضور', 'التاريخ', 'الموضوع', 'الاجتماع', 'سؤال',
    ];

    /** @return list<TranscriptLine> */
    public function parse(string $raw): array
    {
        $raw = preg_replace('/^\xEF\xBB\xBF/', '', $raw) ?? $raw;
        $rows = preg_split('/\R/u', $raw) ?: [];
        $lines = [];

        foreach ($rows as $index => $row) {
            $row = trim($row);
            if ($row === '' || $this->isCueNoise($row)) {
                continue;
            }

            [$speaker, $text] = $this->split($row);
            if ($text === '') {
                continue;
            }

            $lines[] = new TranscriptLine($index + 1, $speaker, $text);
        }

        return $lines;
    }

    private function isCueNoise(string $row): bool
    {
        return strcasecmp($row, 'WEBVTT') === 0
            || preg_match('/^\d+$/', $row) === 1
            || preg_match('/^\d{1,2}:\d{2}:\d{2}[.,]\d{3}\s*-->\s*\d{1,2}:\d{2}:\d{2}[.,]\d{3}/', $row) === 1;
    }

    /** @return array{0: ?string, 1: string} */
    private function split(string $row): array
    {
        $timestamp = '(?:[\[(]?\d{1,2}:\d{2}(?::\d{2})?(?:[.,]\d+)?[\])]?\s*[-–]?\s*)?';
        $pattern = '/^'.$timestamp.'[-*•\s]*\**(?<label>\p{L}[\p{L}\p{N} .\'_-]{0,40}?)\**\s*(?:[\[(][^\])]{0,12}[\])])?\s*[:：]\s*\**\s*(?<text>.+)$/u';

        if (preg_match($pattern, $row, $m) === 1) {
            $label = trim($m['label']);
            $words = preg_split('/\s+/u', $label) ?: [];
            $reserved = in_array(mb_strtolower($label), self::RESERVED, true);

            if (! $reserved && count($words) <= 4) {
                return [$label, trim($m['text'])];
            }
        }

        $stripped = preg_replace('/^[\[(]?\d{1,2}:\d{2}(?::\d{2})?(?:[.,]\d+)?[\])]?\s*[-–]?\s*/u', '', $row) ?? $row;

        return [null, trim($stripped)];
    }
}
