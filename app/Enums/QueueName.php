<?php

namespace App\Enums;

/**
 * Queue names used by the lecture notification pipeline
 *
 * Centralizing them here avoids duplicating queue names throughout the
 * application and keeps workers and jobs consistent
 * 
 * Dispatches notification batches and fan-out jobs
 * Processes notification delivery jobs
 * Handles background maintenance tasks
 */
enum QueueName: string
{
    case FanOut = 'notifications-fanout';

    case Delivery = 'notifications';

    case Maintenance = 'maintenance';
}
