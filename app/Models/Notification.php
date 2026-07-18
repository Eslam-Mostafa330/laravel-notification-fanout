<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Notifications\DatabaseNotification;

/**
 * Extends Laravel's database notification model with a pruning policy
 */
class Notification extends DatabaseNotification
{
    use MassPrunable;

    /**
     * Returns read notifications older than 30 days.
     */
    public function prunable(): Builder
    {
        return static::whereNotNull('read_at')
            ->where('created_at', '<', now()->subDays(30));
    }
}
