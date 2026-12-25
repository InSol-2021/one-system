<?php

use Illuminate\Support\Facades\Schedule;

// Deletes nothing until a period is set in config/retention.php.
Schedule::command('model:prune')->dailyAt('03:30');
