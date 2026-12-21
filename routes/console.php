<?php

use Illuminate\Support\Facades\Schedule;

Schedule::command('courier:sync-pickups --queue')->everyFiveMinutes()->withoutOverlapping();
Schedule::command('queue:work database --stop-when-empty --tries=3 --timeout=60 --max-time=50')->everyMinute()->withoutOverlapping(10);
