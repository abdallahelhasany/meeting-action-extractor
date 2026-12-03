<?php

namespace App\Services;

use App\Enums\ItemKind;
use App\Models\ExtractedItem;
use App\Models\Meeting;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Header numbers for a meeting: counts per kind, action items per owner and the
 * nearest upcoming due date. Removed items are not counted.
 */
class MeetingSummary
{
    public const UNASSIGNED = 'Unassigned';

    /**
     * @return array{actions: int, decisions: int, questions: int, byOwner: Collection<string, int>, nearestDue: ?ExtractedItem, edited: int, manual: int}
     */
    public function for(Meeting $meeting, ?CarbonImmutable $today = null): array
    {
        $today ??= CarbonImmutable::today();
        $items = $meeting->items()->get();
        $actions = $items->where('kind', ItemKind::Action);

        $byOwner = $actions
            ->groupBy(fn (ExtractedItem $i) => $i->owner ?? self::UNASSIGNED)
            ->map->count()
            ->sortByDesc(fn ($count, $owner) => [$owner !== self::UNASSIGNED ? 1 : 0, $count])
            ->sortKeysUsing(fn ($a, $b) => ($a === self::UNASSIGNED) <=> ($b === self::UNASSIGNED));

        $nearest = $actions
            ->filter(fn (ExtractedItem $i) => $i->due_date !== null && $i->due_date->greaterThanOrEqualTo($today))
            ->sortBy(fn (ExtractedItem $i) => $i->due_date->toDateString())
            ->first();

        return [
            'actions' => $actions->count(),
            'decisions' => $items->where('kind', ItemKind::Decision)->count(),
            'questions' => $items->where('kind', ItemKind::Question)->count(),
            'byOwner' => $byOwner,
            'nearestDue' => $nearest,
            'edited' => $items->where('is_edited', true)->count(),
            'manual' => $items->filter->isManual()->count(),
        ];
    }
}
