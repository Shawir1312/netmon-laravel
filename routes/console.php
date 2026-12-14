<?php

use Illuminate\Support\Facades\Schedule;

// Cron:  * * * * * cd /var/www/netmon && php artisan schedule:run >> /dev/null 2>&1
Schedule::command('netmon:poll --duration=55')->everyMinute()->withoutOverlapping(2)->runInBackground();
Schedule::command('netmon:prune')->hourly();
