<?php

use App\Jobs\SendLectureNotificationChunk;
use App\Models\LectureNotificationLog;
use App\Models\User;
use App\Notifications\NewLectureNotification;
use Illuminate\Support\Facades\DB;

/**
 * Runs the delivery job for a chunk of students against $lecture.
 */
function runChunk($lecture, array $userIds): void
{
    $payload = json_encode((new NewLectureNotification($lecture))->payload());

    (new SendLectureNotificationChunk($lecture->id, $payload, $userIds))->handle();
}

it('writes one notification and one ledger row per student', function () {
    $lecture = makeLecture();
    $ids = User::factory()->count(3)->create()->pluck('id')->all();

    runChunk($lecture, $ids);

    expect(DB::table('notifications')->count())->toBe(3);
    expect(LectureNotificationLog::count())->toBe(3);
});

it('is idempotent when the same chunk runs twice', function () {
    $lecture = makeLecture();
    $ids = User::factory()->count(3)->create()->pluck('id')->all();

    runChunk($lecture, $ids);
    runChunk($lecture, $ids); // a retry

    expect(DB::table('notifications')->count())->toBe(3); // not 6
    expect(LectureNotificationLog::count())->toBe(3);
});

it('only notifies students not already in the ledger', function () {
    $lecture = makeLecture();
    $ids = User::factory()->count(3)->create()->pluck('id')->all();

    LectureNotificationLog::insert([
        'lecture_id' => $lecture->id,
        'user_id' => $ids[0],
        'notified_at' => now(),
    ]);

    runChunk($lecture, $ids);

    expect(DB::table('notifications')->count())->toBe(2); // only the two remaining
    expect(LectureNotificationLog::count())->toBe(3);
});

it('stores the pre-rendered payload on every notification', function () {
    $lecture = makeLecture('Databases 101');
    $ids = User::factory()->count(2)->create()->pluck('id')->all();

    runChunk($lecture, $ids);

    $payloads = DB::table('notifications')->pluck('data')->unique();

    expect($payloads)->toHaveCount(1);
    expect(json_decode($payloads->first(), true))
        ->title->toBe('Databases 101')
        ->lecture_id->toBe($lecture->id);
});
