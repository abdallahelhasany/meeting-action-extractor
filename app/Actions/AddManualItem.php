<?php

namespace App\Actions;

use App\Enums\ItemKind;
use App\Models\ExtractedItem;
use App\Models\Meeting;

class AddManualItem
{
    /** @param  array{kind: string, text: string, owner?: ?string, due_date?: ?string, source_line?: int|string|null}  $data */
    public function handle(Meeting $meeting, array $data): ExtractedItem
    {
        $kind = ItemKind::from($data['kind']);
        $isAction = $kind === ItemKind::Action;
        $owner = isset($data['owner']) ? trim($data['owner']) : '';
        $source = $data['source_line'] ?? null;

        return $meeting->items()->create([
            'kind' => $kind,
            'text' => trim($data['text']),
            'owner' => $isAction && $owner !== '' ? $owner : null,
            'due_date' => $isAction && ! empty($data['due_date']) ? $data['due_date'] : null,
            'source_line' => $source === null || $source === '' ? null : (int) $source,
            'origin' => ExtractedItem::ORIGIN_MANUAL,
            'is_edited' => false,
        ]);
    }
}
