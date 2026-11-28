<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Notifications\Notification;
use Throwable;

/**
 * Delivers notifications without letting a delivery problem break the action
 * that triggered it. Database rows and web push both go through here.
 */
class NotificationService
{
    public function send(?User $recipient, Notification $notification): void
    {
        if ($recipient === null || ! $recipient->isActive()) {
            return;
        }

        try {
            $recipient->notify($notification);
        } catch (Throwable $exception) {
            report($exception);
        }
    }
}
