<?php


namespace Database\Seeders;

use App\Enums\UserRole;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class CourseStudentSeeder extends Seeder
{
    private const CHUNK = 10000;

    public function run(): void
    {
        DB::disableQueryLog();

        $courses = DB::table('courses')->select('id', 'title')->get()->keyBy('id');

        $students = DB::table('users')
            ->where('role', UserRole::STUDENT->value)
            ->selectRaw('MIN(id) AS min_id, MAX(id) AS max_id, COUNT(*) AS total')
            ->first();

        $this->command->info(
            'Enrolling ' . number_format($students->total) . ' students into ' . $courses->count() . ' courses...'
        );

        $progressBar = $this->command->getOutput()->createProgressBar(
            $students->total * $courses->count()
        );

        $counts = [];

        foreach ($courses as $course) {
            $counts[$course->id] = 0;

            for (
                $start = $students->min_id;
                $start <= $students->max_id;
                $start += self::CHUNK
            ) {
                $counts[$course->id] += DB::affectingStatement(
                    'INSERT IGNORE INTO course_students (course_id, user_id, created_at, updated_at)
                        SELECT ?, id, NOW(), NOW()
                        FROM users
                        WHERE role = ? AND id >= ? AND id < ?',
                    [
                        $course->id,
                        UserRole::STUDENT->value,
                        $start,
                        $start + self::CHUNK,
                    ]
                );

                $progressBar->advance(min(self::CHUNK, $students->max_id - $start + 1));
            }
        }

        $progressBar->finish();

        $this->command->newLine();

        foreach ($counts as $courseId => $count) {
            $this->command->info(
                "Enrolled {$count} students into: {$courses[$courseId]->title}"
            );
        }
    }
}
