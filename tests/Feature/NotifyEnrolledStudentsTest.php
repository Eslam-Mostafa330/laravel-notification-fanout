<?php

use App\Enums\QueueName;
use App\Events\LectureCreated;
use App\Jobs\DispatchLectureNotificationChunks;
use App\Listeners\NotifyEnrolledStudents;
use Illuminate\Bus\PendingBatch;
use Illuminate\Support\Facades\Bus;

it('dispatches a single fan-out job in a batch on the delivery queue', function () {
    Bus::fake();

    $lecture = makeLecture();

    (new NotifyEnrolledStudents())->handle(new LectureCreated($lecture));

    Bus::assertBatched(fn (PendingBatch $batch) =>
        $batch->name === "notify-lecture-{$lecture->id}"
        && ($batch->options['queue'] ?? null) === QueueName::Delivery->value
        && $batch->jobs->count() === 1
        && $batch->jobs->first() instanceof DispatchLectureNotificationChunks
    );
});
