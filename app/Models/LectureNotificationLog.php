<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;

class LectureNotificationLog extends Model
{
    use MassPrunable;

    public $timestamps = false;

    protected $fillable = [
        'lecture_id',
        'user_id',
        'notified_at',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'notified_at' => 'datetime',
        ];
    }

    /**
     * Returns notification log entries older than one day
     */
    public function prunable(): Builder
    {
        return static::where('notified_at', '<', now()->subDay());
    }
}
