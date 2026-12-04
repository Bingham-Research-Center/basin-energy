<?php

namespace App\Console;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Console\Kernel as ConsoleKernel;

/**
 * Class Kernel.
 */
class Kernel extends ConsoleKernel
{
    /**
     * The Artisan commands provided by your application.
     *
     * @var array
     */
    protected $commands = [
        //
    ];

    /**
     * Define the application's command schedule.
     *
     * @param  \Illuminate\Console\Scheduling\Schedule  $schedule
     * @return void
     */
   protected function schedule(Schedule $schedule)
{
    // Import new Carbon Mapper observations daily at 2:00 AM.
    $schedule->command('carbon-mapper:import')
        ->dailyAt('02:00')
        ->withoutOverlapping();

// Check Carbon Mapper credentials hourly and warn before expiration.
$schedule->command('carbon-mapper:check-credentials')
    ->hourly()
    ->withoutOverlapping();

    // Process only newsletters explicitly scheduled for month-end delivery.
    // Continuation batches allow resuming after temporary mail provider errors.
    $schedule->command('broadcast:deliver')
        ->everyMinute()
        ->withoutOverlapping(10);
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
