<?php

namespace Database\Factories;

use App\Models\Agency;
use App\Models\Membership;
use App\Models\Project;
use App\Models\TimeEntry;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<TimeEntry> */
class TimeEntryFactory extends Factory
{
    public function definition(): array
    {
        $started = now()->subHours(2)->startOfMinute();

        return [
            'agency_id' => Agency::factory(),
            'membership_id' => Membership::factory(),
            'project_id' => Project::factory(),
            'task_id' => null,
            'started_at' => $started,
            'ended_at' => $started->copy()->addHour(),
            'duration_minutes' => 60,
            'billable' => true,
            'note' => null,
            'source' => TimeEntry::SOURCE_MANUAL,
        ];
    }
}
