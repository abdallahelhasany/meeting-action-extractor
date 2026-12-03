<?php

namespace App\Services;

use App\Enums\ItemKind;
use App\Models\ExtractedItem;
use App\Models\Meeting;
use Illuminate\Support\Collection;

class MeetingExporter
{
    /** @return list<string> */
    public static function csvHeader(): array
    {
        return ['type', 'text', 'owner', 'due_date', 'due_phrase', 'source_line', 'source_text', 'origin', 'edited'];
    }

    public function csv(Meeting $meeting): string
    {
        $lines = $meeting->lines()->get()->keyBy('number');
        $handle = fopen('php://temp', 'r+');
        fwrite($handle, "\xEF\xBB\xBF");
        fputcsv($handle, self::csvHeader(), ',', '"', '');

        foreach ($this->sortedItems($meeting) as $item) {
            $line = $item->source_line === null ? null : $lines->get($item->source_line);
            fputcsv($handle, array_map($this->safeCell(...), [
                $item->kind->value,
                $item->text,
                $item->owner ?? '',
                $item->due_date?->toDateString() ?? '',
                $item->due_phrase ?? '',
                $item->source_line ?? '',
                $line === null ? '' : trim(($line->speaker ? $line->speaker.': ' : '').$line->text),
                $item->origin,
                $item->is_edited ? 'yes' : 'no',
            ]), ',', '"', '');
        }

        rewind($handle);
        $csv = stream_get_contents($handle);
        fclose($handle);

        return $csv;
    }

    public function markdown(Meeting $meeting): string
    {
        $items = $this->sortedItems($meeting)->groupBy(fn (ExtractedItem $i) => $i->kind->value);
        $out = '# '.$meeting->title."\n\n";
        $out .= '*Meeting date: '.$meeting->meeting_date->toDateString()."*\n";

        $actions = $items->get('action', collect());
        $out .= "\n## Action items\n\n";
        if ($actions->isEmpty()) {
            $out .= "_None._\n";
        }
        foreach ($actions as $item) {
            $out .= '- [ ] '.$this->oneLine($item->text);
            $out .= ' (owner: '.($item->owner ?? 'unassigned');
            $out .= $item->due_date ? ', due '.$item->due_date->toDateString() : '';
            $out .= ')'.$this->lineRef($item)."\n";
        }

        foreach ([ItemKind::Decision, ItemKind::Question] as $kind) {
            $out .= "\n## ".$kind->label()."\n\n";
            $group = $items->get($kind->value, collect());
            if ($group->isEmpty()) {
                $out .= "_None._\n";
            }
            foreach ($group as $item) {
                $out .= '- '.$this->oneLine($item->text).$this->lineRef($item)."\n";
            }
        }

        return $out;
    }

    /** @return Collection<int, ExtractedItem> */
    private function sortedItems(Meeting $meeting)
    {
        return $meeting->items()->get()->sortBy([
            fn ($a, $b) => array_search($a->kind, ItemKind::cases(), true) <=> array_search($b->kind, ItemKind::cases(), true),
            fn ($a, $b) => ($a->source_line ?? PHP_INT_MAX) <=> ($b->source_line ?? PHP_INT_MAX),
            fn ($a, $b) => $a->id <=> $b->id,
        ])->values();
    }

    private function lineRef(ExtractedItem $item): string
    {
        return $item->source_line === null ? '' : ' [line '.$item->source_line.']';
    }

    private function oneLine(string $text): string
    {
        return trim(preg_replace('/\s+/u', ' ', $text) ?? $text);
    }

    /** Stops spreadsheet apps from running a cell that starts with a formula character. */
    private function safeCell(mixed $value): mixed
    {
        if (is_string($value) && $value !== '' && in_array($value[0], ['=', '+', '-', '@', "\t", "\r"], true)) {
            return "'".$value;
        }

        return $value;
    }
}
