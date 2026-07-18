<?php

use App\Jobs\DispatchLectureNotificationChunks;
use App\Models\Course;

it('adds one chunk job per CHUNK_SIZE students', function () {
    $course = Course::create(['title' => 'Backend Development']);
    $lecture = $course->lectures()->create(['title' => 'Intro']);

    enrollStudents($course, DispatchLectureNotificationChunks::CHUNK_SIZE + 1);

    [$job, $batch] = (new DispatchLectureNotificationChunks($lecture))->withFakeBatch();
    $job->handle();

    expect($batch->added)->toHaveCount(2);
    expect($batch->added[0]->userIds)->toHaveCount(DispatchLectureNotificationChunks::CHUNK_SIZE);
    expect($batch->added[1]->userIds)->toHaveCount(1);
});

it('passes the lecture id and rendered payload down to each chunk', function () {
    $course = Course::create(['title' => 'Backend Development']);
    $lecture = $course->lectures()->create(['title' => 'Intro']);
    enrollStudents($course, 5);

    [$job, $batch] = (new DispatchLectureNotificationChunks($lecture))->withFakeBatch();
    $job->handle();

    $chunk = $batch->added[0];

    expect($chunk->lectureId)->toBe($lecture->id);
    expect(json_decode($chunk->payload, true)['title'])->toBe('Intro');
    expect($chunk->userIds)->toHaveCount(5);
});

it('adds no chunks for a course with no students', function () {
    $course = Course::create(['title' => 'Empty']);
    $lecture = $course->lectures()->create(['title' => 'Intro']);

    [$job, $batch] = (new DispatchLectureNotificationChunks($lecture))->withFakeBatch();
    $job->handle();

    expect($batch->added)->toBeEmpty();
});
