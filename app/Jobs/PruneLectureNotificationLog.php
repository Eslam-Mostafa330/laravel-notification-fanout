<?php

namespace App\Jobs;

use App\Enums\QueueName;
use App\Models\LectureNotificationLog;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

/**
 * Removes the notification log entries for a lecture after notification
 * processing is complete, keeping the idempotency ledger small
 */
class PruneLectureNotificationLog implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    /**
     * Maximum number of rows deleted per query.
     */
    private const DELETE_CHUNK = 5000;

    public int $tries = 3;

    public int $backoff = 30;

    public function __construct(public readonly int $lectureId)
    {
        $this->onQueue(QueueName::Maintenance->value);
    }

    /**
     * Deletes the lecture's notification log entries in batches.
     */
    public function handle(): void
    {
        $deleted = 0;

        do {
            $justDeleted = LectureNotificationLog::where('lecture_id', $this->lectureId)
                ->limit(self::DELETE_CHUNK)
                ->delete();

            $deleted += $justDeleted;
        } while ($justDeleted > 0);

        Log::info('Pruned lecture notification ledger', [
            'lecture_id'   => $this->lectureId,
            'rows_deleted' => $deleted,
        ]);
    }
}
