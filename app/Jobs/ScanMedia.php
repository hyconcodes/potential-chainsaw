<?php

namespace App\Jobs;

use App\Models\Media;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Hook point for media moderation. A classifier can later inspect the file and
 * set a status or the manual-review flag. Until then uploads stay approved so
 * members are not blocked by a feature that has no provider yet.
 */
class ScanMedia implements ShouldQueue
{
    use Queueable;

    public function __construct(public Media $media) {}

    public function handle(): void
    {
        // Intentionally empty: plug a classifier in here.
    }
}
