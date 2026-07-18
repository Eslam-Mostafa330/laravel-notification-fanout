<?php

namespace App\Events;

use App\Models\Lecture;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * Event dispatched when a new lecture is created, allowing listeners
 * to perform post-creation actions
 */
class LectureCreated
{
    use Dispatchable, SerializesModels;

    public function __construct(public readonly Lecture $lecture)
    {
        //
    }
}
