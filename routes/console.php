<?php

use Illuminate\Support\Facades\Schedule;

Schedule::command('tanza:purge-documents')->dailyAt('02:00');
Schedule::command('auth:clear-resets')->daily();
Schedule::command('queue:prune-failed --hours=720')->daily();
