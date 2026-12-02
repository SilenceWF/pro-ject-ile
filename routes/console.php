<?php

use Illuminate\Support\Facades\Schedule;

// Morning summary for project leads (Monday–Friday). The time is set in Admin → Settings;
// the command itself checks whether it is due, so this only needs to run every minute.
Schedule::command('digest:send')->weekdays()->everyMinute()->withoutOverlapping();

// Nightly Microsoft 365 directory sync (does nothing until switched on in Admin → Settings).
Schedule::command('entra:sync')->dailyAt('02:15')->withoutOverlapping();
