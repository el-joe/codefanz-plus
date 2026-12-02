<?php

namespace App\Events;

use App\Models\WatchedProject;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * A new Mostaql project was ingested and processed (keyword score, AI analysis when it ran, notification decision).
 * Hook point for n8n: the outbound event "project_watch.new_project".
 */
class WatchedProjectDiscovered
{
    use Dispatchable, SerializesModels;

    /**
     * @param  bool  $notify  whether the project passed the email notification mode
     */
    public function __construct(public WatchedProject $project, public bool $notify) {}
}
