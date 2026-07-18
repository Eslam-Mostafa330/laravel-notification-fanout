<?php

use App\Models\LectureNotificationLog;
use App\Models\Notification;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

/**
 * Runs the daily cleanup for the application's notification-related models.
 */
Schedule::command('model:prune', [
    '--model' => [
        Notification::class,
        LectureNotificationLog::class,
    ],
])->dailyAt('03:30');
