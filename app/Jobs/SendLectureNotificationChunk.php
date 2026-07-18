<?php

namespace App\Jobs;

use App\Models\LectureNotificationLog;
use App\Models\User;
use App\Notifications\NewLectureNotification;
use Illuminate\Bus\Batchable;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

class SendLectureNotificationChunk implements ShouldQueue
{
    use Batchable, Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    /**
     * Allows unlimited retries while waiting for the overlap lock.
     */
    public int $tries = 0;

    public int $maxExceptions = 3;

    public int $backoff = 30;

    /**
     * Creates a notification chunk using pre-built notification data.
     */
    public function __construct(
        public readonly int $lectureId,
        public readonly string $payload,
        public readonly array $userIds,
    ) {}

    /**
     * Prevents concurrent execution of the same notification chunk
     */
    public function middleware(): array
    {
        return [
            (new WithoutOverlapping($this->lockKey()))
                ->releaseAfter(10)
                ->expireAfter(180),
        ];
    }

    /**
     * Generates a unique lock key for this notification chunk
     */
    private function lockKey(): string
    {
        $ids = $this->userIds;
        sort($ids);

        return 'lecture-chunk:' . $this->lectureId . ':' . md5(implode(',', $ids));
    }

    /**
     * Sends notifications in bulk while preventing duplicate deliveries
     */
    public function handle(): void
    {
        if ($this->batch()?->cancelled()) {
            return;
        }

        $alreadyNotified = $this->alreadyNotified();
        $remainingIds = array_values(array_diff($this->userIds, $alreadyNotified));

        if (empty($remainingIds)) {
            Log::info('Chunk already fully notified on a previous attempt, skipping', [
                'lecture_id' => $this->lectureId,
                'batch_id' => $this->batch()?->id,
            ]);

            return;
        }

        $now = now();
        $notificationRows = [];
        $logRows = [];

        foreach ($remainingIds as $userId) {
            $notificationRows[] = [
                'id' => (string) Str::orderedUuid(),
                'type' => NewLectureNotification::class,
                'notifiable_type' => User::class,
                'notifiable_id' => $userId,
                'data' => $this->payload,
                'read_at' => null,
                'created_at' => $now,
                'updated_at' => $now,
            ];

            $logRows[] = [
                'lecture_id' => $this->lectureId,
                'user_id' => $userId,
                'notified_at' => $now,
            ];
        }

        DB::transaction(function () use ($notificationRows, $logRows) {
            DB::table('notifications')->insert($notificationRows);
            LectureNotificationLog::insertOrIgnore($logRows);
        });

        Log::info('Lecture notification chunk sent', [
            'lecture_id' => $this->lectureId,
            'batch_id' => $this->batch()?->id,
            'student_count' => count($remainingIds),
            'skipped_already_notified' => count($alreadyNotified),
        ]);
    }

    /**
     * Students in this chunk a previous attempt has already written.
     *
     * @return array<int>
     */
    private function alreadyNotified(): array
    {
        return LectureNotificationLog::where('lecture_id', $this->lectureId)
            ->whereIn('user_id', $this->userIds)
            ->pluck('user_id')
            ->all();
    }

    /**
     * Logs the users who were not notified after the job permanently fails.
     */
    public function failed(Throwable $exception): void
    {
        Log::error('Lecture notification chunk failed permanently', [
            'lecture_id' => $this->lectureId,
            'batch_id' => $this->batch()?->id,
            'user_ids_still_missing' => array_values(
                array_diff($this->userIds, $this->alreadyNotified())
            ),
            'error' => $exception->getMessage(),
        ]);
    }
}
