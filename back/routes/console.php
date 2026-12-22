<?php

use App\Jobs\SendIdleFollowUpsJob;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('media:prune')->daily();
Schedule::job(new SendIdleFollowUpsJob)->everyThirtyMinutes();
