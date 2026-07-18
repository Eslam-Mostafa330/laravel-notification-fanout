<?php

namespace Database\Seeders;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\LazyCollection;

class StudentUserSeeder extends Seeder
{
    private const TOTAL = 1000000;

    private const CHUNK = 1000;

    /**
     * Seeds student users.
     */
    public function run(): void
    {
        DB::disableQueryLog();

        $password = Hash::make('password');
        $now = now();

        $students = LazyCollection::make(function () use ($password, $now) {
            for ($i = 1; $i <= self::TOTAL; $i++) {
                yield [
                    'name'              => "student_{$i}",
                    'email'             => "student_{$i}@demo.test",
                    'password'          => $password,
                    'role'              => UserRole::STUDENT->value,
                    'email_verified_at' => $now,
                    'created_at'        => $now,
                    'updated_at'        => $now,
                ];
            }
        });

        $this->command->info('Seeding ' . number_format(self::TOTAL) . ' students...');

        $progressBar = $this->command->getOutput()->createProgressBar(self::TOTAL);
        $progressBar->setRedrawFrequency(self::CHUNK);

        foreach ($students->chunk(self::CHUNK) as $chunk) {
            User::insertOrIgnore($chunk->all());

            $progressBar->advance($chunk->count());
        }

        $progressBar->finish();

        $this->command->newLine();
    }
}
