<?php

namespace App\Policies;

use App\Models\ExtractedItem;
use App\Models\User;

class ExtractedItemPolicy
{
    public function update(User $user, ExtractedItem $item): bool
    {
        return $item->meeting->user_id === $user->id;
    }

    public function delete(User $user, ExtractedItem $item): bool
    {
        return $this->update($user, $item);
    }

    public function restore(User $user, ExtractedItem $item): bool
    {
        return $this->update($user, $item);
    }
}
