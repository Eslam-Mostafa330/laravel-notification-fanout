<?php

use App\Notifications\NewLectureNotification;

it('builds the payload from the lecture', function () {
    $lecture = makeLecture('Queues in Depth');

    $payload = (new NewLectureNotification($lecture))->payload();

    expect($payload)
        ->lecture_id->toBe($lecture->id)
        ->course_id->toBe($lecture->course_id)
        ->title->toBe('Queues in Depth');

    expect($payload['message'])->toContain('Queues in Depth');
});
