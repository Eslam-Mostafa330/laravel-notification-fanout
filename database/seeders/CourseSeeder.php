<?php

namespace Database\Seeders;

use App\Models\Course;
use Illuminate\Database\Seeder;

class CourseSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        foreach (['Backend Development', 'Frontend Development'] as $title) {
            Course::firstOrCreate(['title' => $title]);
        }
    }
}
