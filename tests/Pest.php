<?php

use App\Enums\UserRole;
use App\Models\Course;
use App\Models\Lecture;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->in('Feature');

/**
 * Create a persisted lecture together with its parent course.
 */
function makeLecture(string $title = 'Intro to Queues'): Lecture
{
    $course = Course::create(['title' => 'Backend Development']);

    return $course->lectures()->create(['title' => $title]);
}

/**
 * Bulk-insert $count students enrolled in $course. Returns their ids.
 *
 * @return array<int>
 */
function enrollStudents(Course $course, int $count): array
{
    $now = now();

    $users = [];
    for ($i = 0; $i < $count; $i++) {
        $users[] = [
            'name' => "Student {$i}",
            'email' => "student{$i}@example.test",
            'role' => UserRole::STUDENT->value,
            'password' => 'x',
            'created_at' => $now,
            'updated_at' => $now,
        ];
    }
    foreach (array_chunk($users, 1000) as $chunk) {
        DB::table('users')->insert($chunk);
    }

    $ids = DB::table('users')->pluck('id')->all();

    $enrollments = array_map(fn ($id) => [
        'course_id' => $course->id,
        'user_id' => $id,
        'created_at' => $now,
        'updated_at' => $now,
    ], $ids);
    foreach (array_chunk($enrollments, 1000) as $chunk) {
        DB::table('course_students')->insert($chunk);
    }

    return $ids;
}
