<?php

namespace App\Policies;

use App\Models\Meeting;
use App\Models\User;

class MeetingPolicy
{
    public function view(User $user, Meeting $meeting): bool
    {
        return $meeting->user_id === $user->id;
    }

    public function update(User $user, Meeting $meeting): bool
    {
        return $this->view($user, $meeting);
    }

    public function delete(User $user, Meeting $meeting): bool
    {
        return $this->view($user, $meeting);
    }
}
