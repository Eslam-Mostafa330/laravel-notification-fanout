<?php

namespace App\Notifications;

use App\Models\Lecture;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

class NewLectureNotification extends Notification
{
    use Queueable;

    /**
     * Create a new notification instance.
     */
    public function __construct(public readonly Lecture $lecture)
    {
        //
    }

    /**
     * Get the notification's delivery channels.
     *
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toDatabase(object $notifiable): array
    {
        return $this->payload();
    }

    /**
     * Returns the notification payload used by both notify() and bulk inserts.
     */
    public function payload(): array
    {
        return [
            'lecture_id' => $this->lecture->id,
            'course_id'  => $this->lecture->course_id,
            'title'      => $this->lecture->title,
            'message'    => "New lecture \"{$this->lecture->title}\" was added to your course.",
        ];
    }
}
