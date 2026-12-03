<?php

namespace Database\Factories;

use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

class MeetingFactory extends Factory
{
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'title' => 'Weekly product sync',
            'meeting_date' => '2026-12-02',
            'participants' => ['Sara', 'Omar'],
            'transcript' => "Sara: I'll send the budget by Friday.",
            'analysis_status' => 'pending',
        ];
    }
}
