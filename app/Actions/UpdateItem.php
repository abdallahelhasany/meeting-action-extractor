<?php

namespace App\Actions;

use App\Enums\ItemKind;
use App\Models\ExtractedItem;
use Illuminate\Support\Facades\DB;

/**
 * Applies a user's edit to an item. The first edit of an extracted item snapshots
 * the values the analyzer produced, so the UI can show what changed. Items the user
 * added themselves are marked by origin, not by the edited flag.
 */
class UpdateItem
{
    /** @param  array{text?: string, owner?: ?string, due_date?: ?string}  $data */
    public function handle(ExtractedItem $item, array $data): ExtractedItem
    {
        return DB::transaction(function () use ($item, $data) {
            $isAction = $item->kind === ItemKind::Action;

            $new = ['text' => trim($data['text'] ?? $item->text)];
            $current = ['text' => $item->text];

            if ($isAction) {
                $owner = array_key_exists('owner', $data) ? $this->blankToNull($data['owner']) : $item->owner;
                $due = array_key_exists('due_date', $data) ? $this->blankToNull($data['due_date']) : $item->due_date?->toDateString();
                $new += ['owner' => $owner, 'due_date' => $due];
                $current += ['owner' => $item->owner, 'due_date' => $item->due_date?->toDateString()];
            }

            if ($new === $current) {
                return $item;
            }

            if (! $item->isManual() && $item->original === null) {
                $item->original = [
                    'text' => $item->text,
                    'owner' => $item->owner,
                    'due_date' => $item->due_date?->toDateString(),
                    'due_phrase' => $item->due_phrase,
                ];
            }

            $item->text = $new['text'];
            if ($isAction) {
                if (($new['due_date'] ?? null) !== $current['due_date']) {
                    $item->due_phrase = null;
                }
                $item->owner = $new['owner'];
                $item->due_date = $new['due_date'];
            }
            $item->is_edited = ! $item->isManual();
            $item->save();

            return $item;
        });
    }

    private function blankToNull(?string $value): ?string
    {
        $value = $value === null ? null : trim($value);

        return $value === '' ? null : $value;
    }
}
