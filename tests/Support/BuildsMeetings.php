<?php

namespace Tests\Support;

use App\Actions\CreateMeeting;
use App\Models\Meeting;
use App\Models\User;

trait BuildsMeetings
{
    protected function meetingFor(User $user, string $transcript, string $date = '2026-12-02', string $participants = '', string $title = 'Weekly sync'): Meeting
    {
        [$meeting] = app(CreateMeeting::class)->handle($user, [
            'title' => $title,
            'meeting_date' => $date,
            'participants' => $participants,
            'transcript' => $transcript,
        ]);

        return $meeting;
    }
}
