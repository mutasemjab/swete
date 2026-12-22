<?php

namespace App\Console;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Console\Kernel as ConsoleKernel;

class Kernel extends ConsoleKernel
{
    /**
     * Define the application's command schedule.
     *
     * @param  \Illuminate\Console\Scheduling\Schedule  $schedule
     * @return void
     */
    protected function schedule(Schedule $schedule)
    {
        // Requires a real server cron hitting `php artisan schedule:run` to actually fire.
        $schedule->command('maintenance:notify-due-scheduled-visits')->dailyAt('08:00')->withoutOverlapping();
        $schedule->command('projects:notify-execution')->hourly()->withoutOverlapping();
        $schedule->command('app:backup')->daily();
    }

    /**
     * Register the commands for the application.
     *
     * @return void
     */
    protected function commands()
    {
        $this->load(__DIR__.'/Commands');

        require base_path('routes/console.php');
    }
}
