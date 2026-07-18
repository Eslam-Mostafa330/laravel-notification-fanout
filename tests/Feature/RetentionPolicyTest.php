<?php

use App\Models\LectureNotificationLog;
use App\Models\Notification;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Insert a raw notification row with explicit read/created timestamps.
 */
function insertNotification(?string $readAt, string $createdAt): string
{
    $id = (string) Str::orderedUuid();

    DB::table('notifications')->insert([
        'id' => $id,
        'type' => App\Notifications\NewLectureNotification::class,
        'notifiable_type' => User::class,
        'notifiable_id' => 1,
        'data' => '{}',
        'read_at' => $readAt,
        'created_at' => $createdAt,
        'updated_at' => $createdAt,
    ]);

    return $id;
}

it('prunes only notifications that are read and at least 30 days old', function () {
    $readOld = insertNotification(readAt: now()->subDays(31), createdAt: now()->subDays(40));
    $unreadOld = insertNotification(readAt: null, createdAt: now()->subDays(40));
    $readRecent = insertNotification(readAt: now(), createdAt: now()->subDays(5));

    $prunable = (new Notification)->prunable()->pluck('id')->all();

    expect($prunable)
        ->toContain($readOld)
        ->not->toContain($unreadOld)
        ->not->toContain($readRecent);
});

it('prunes ledger rows older than a day', function () {
    $lecture = makeLecture();
    $users = User::factory()->count(2)->create();

    LectureNotificationLog::insert([
        ['lecture_id' => $lecture->id, 'user_id' => $users[0]->id, 'notified_at' => now()->subDays(2)],
        ['lecture_id' => $lecture->id, 'user_id' => $users[1]->id, 'notified_at' => now()],
    ]);

    expect((new LectureNotificationLog)->prunable()->count())->toBe(1);
});
