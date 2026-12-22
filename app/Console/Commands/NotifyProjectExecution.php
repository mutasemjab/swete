<?php

namespace App\Console\Commands;

use App\Models\Project;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class NotifyProjectExecution extends Command
{
    protected $signature = 'projects:notify-execution';
    protected $description = 'Notify the project team when execution begins and one week before its end.';

    public function handle(): int
    {
        $today = today();
        $count = 0;
        Project::where('is_current', true)->where('status', 'active')
            ->whereNotNull('execution_start_date')->whereDate('execution_end_date', '>=', $today)
            ->chunkById(100, function ($projects) use ($today, &$count) {
                foreach ($projects as $project) {
                    $events = [];
                    if ($project->execution_start_date->lte($today)) {
                        $events['project_started'] = $project->execution_start_date->toDateString();
                    }
                    if ($project->execution_end_date->lte($today->copy()->addWeek())) {
                        $events['project_ending'] = $project->execution_end_date->toDateString();
                    }
                    $team = User::where('status', true)->whereIn('id', array_filter([
                        $project->manager_id, $project->engineer_id, $project->foreman_id, $project->created_by,
                    ]))->pluck('id');
                    foreach ($events as $kind => $date) {
                        foreach ($team as $userId) {
                            $count += DB::table('maintenance_notifications')->insertOrIgnore([
                                'user_id' => $userId, 'kind' => $kind,
                                'dedupe_key' => $kind.':'.$project->id.':'.$date,
                                'data' => json_encode(['project_id' => $project->id, 'number' => $project->number, 'date' => $date], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
                                'created_at' => now(), 'updated_at' => now(),
                            ]);
                        }
                    }
                }
            });
        $this->info("Created {$count} project notifications.");

        return self::SUCCESS;
    }
}
