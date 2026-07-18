<?php

namespace App\Listeners;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Queue\InteractsWithQueue;
use App\Enums\QueueName;
use App\Events\LectureCreated;
use App\Jobs\DispatchLectureNotificationChunks;
use App\Jobs\PruneLectureNotificationLog;
use App\Notifications\LectureNotificationBatchFailed;
use Illuminate\Bus\Batch;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Throwable;

/**
 * Queues and coordinates the notification pipeline for newly created lectures
 */
class NotifyEnrolledStudents implements ShouldQueue
{
    use InteractsWithQueue;

    /**
     * Retries transient failures before marking the listener as failed
     */
    public int $tries = 3;

    public int $backoff = 15;

    /**
     * Delay before cleaning up the notification ledger after the batch completes
     */
    private const LEDGER_CLEANUP_DELAY_MINUTES = 2;

    /**
     * Runs this listener on the notification fan-out queue
     */
    public function viaQueue(): string
    {
        return QueueName::FanOut->value;
    }

    /**
     * Starts the notification batch for the lecture and schedules
     * ledger cleanup once the batch completes successfully
     */
    public function handle(LectureCreated $event): void
    {
        $lecture = $event->lecture;

        $cleanupDelayMinutes = self::LEDGER_CLEANUP_DELAY_MINUTES;

        Bus::batch([new DispatchLectureNotificationChunks($lecture)])
            ->name("notify-lecture-{$lecture->id}")
            ->onQueue(QueueName::Delivery->value)
            ->allowFailures()
            ->then(function (Batch $batch) use ($lecture, $cleanupDelayMinutes) {
                Log::info('Lecture notification batch completed', [
                    'lecture_id' => $lecture->id,
                    'batch_id' => $batch->id,
                    'total_jobs' => $batch->totalJobs,
                ]);
                
                PruneLectureNotificationLog::dispatch($lecture->id)
                    ->delay(now()->addMinutes($cleanupDelayMinutes));
            })
            ->catch(function (Batch $batch, Throwable $e) use ($lecture) {
                Log::warning('Lecture notification batch had failures', [
                    'lecture_id' => $lecture->id,
                    'batch_id' => $batch->id,
                    'failed_jobs' => $batch->failedJobs,
                    'error' => $e->getMessage(),
                ]);

                Notification::route('mail', config('mail.admin_address'))
                    ->notify(new LectureNotificationBatchFailed($lecture, $batch->id, $e));
            })
            ->dispatch();
    }
}
