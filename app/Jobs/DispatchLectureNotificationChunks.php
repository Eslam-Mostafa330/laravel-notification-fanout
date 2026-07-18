<?php

namespace App\Jobs;

use App\Models\Lecture;
use App\Notifications\NewLectureNotification;
use Illuminate\Bus\Batchable;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Dispatches notification chunk jobs for enrolled students
 */
class DispatchLectureNotificationChunks implements ShouldQueue
{
    use Batchable, Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    /**
     * Number of students processed by each notification chunk.
     */
    public const CHUNK_SIZE = 2000;

    /**
     * Maximum number of chunk jobs added to the batch at once.
     */
    private const ADDS_PER_CALL = 50;

    /**
     * Retries are safe because chunk jobs are idempotent.
     */
    public int $tries = 3;

    public int $backoff = 15;

    /**
     * The queue is not set here: batched jobs always inherit the queue the
     * batch was dispatched on, so onQueue() would be silently ignored.
     */
    public function __construct(public readonly Lecture $lecture){}

    /**
     * Adds notification chunk jobs for all enrolled students in the course
     */
    public function handle(): void
    {
        if ($this->batch()?->cancelled()) {
            return;
        }

        $chunksAdded = 0;
        $pending = [];

        $payload = json_encode((new NewLectureNotification($this->lecture))->payload());

        DB::table('course_students')
            ->where('course_id', $this->lecture->course_id)
            ->select('user_id')
            ->lazyById(self::CHUNK_SIZE, 'user_id', 'user_id')
            ->chunk(self::CHUNK_SIZE)
            ->each(function ($rows) use (&$chunksAdded, &$pending, $payload) {
                $pending[] = new SendLectureNotificationChunk(
                    $this->lecture->id,
                    $payload,
                    $rows->pluck('user_id')->all()
                );
                $chunksAdded++;

                if (count($pending) >= self::ADDS_PER_CALL) {
                    $this->batch()->add($pending);
                    $pending = [];
                }
            });

        if ($pending) {
            $this->batch()->add($pending);
        }

        Log::info('Lecture notification fan-out complete', [
            'lecture_id'   => $this->lecture->id,
            'batch_id'     => $this->batch()?->id,
            'chunks_added' => $chunksAdded,
        ]);
    }
}
