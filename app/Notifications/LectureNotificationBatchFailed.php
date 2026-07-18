<?php

namespace App\Notifications;

use App\Models\Lecture;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Throwable;

/**
 * Admin alert raised the first time any chunk in a lecture's batch fails.
 *
 * Deliberately batch-scoped rather than chunk-scoped: an outage fails every
 * chunk at once, and one alert naming the batch is actionable where hundreds
 * of near-identical mails are not. The per-chunk detail - including exactly
 * which students are still missing - is written to the log by
 * SendLectureNotificationChunk::failed().
 */
class LectureNotificationBatchFailed extends Notification
{
    use Queueable;

    public function __construct(
        public readonly Lecture $lecture,
        public readonly string $batchId,
        public readonly Throwable $exception,
    ) {}

    /**
     * Get the notification's delivery channels.
     *
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    /**
     * Get the mail representation of the notification.
     */
    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject("Lecture notification failed - Lecture #{$this->lecture->id}")
            ->error()
            ->line("Delivery for lecture \"{$this->lecture->title}\" failed after all retries.")
            ->line('Batch: ' . $this->batchId)
            ->line('Error: ' . $this->exception->getMessage())
            ->line('Search the log for "user_ids_still_missing" with this batch id to see exactly which students were missed, then inspect the failed_jobs table to retry.');
    }
}
