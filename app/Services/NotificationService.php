<?php

namespace App\Services;

use App\Models\User;
use App\Notifications\SchoolVerificationNotification;
use App\Notifications\WithdrawalStatusNotification;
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

        if ($notification instanceof WithdrawalStatusNotification
            && ! (bool) app(SettingsService::class)->get('withdraw_enabled')) {
            return;
        }

        if ($notification instanceof SchoolVerificationNotification
            && ! (bool) app(SettingsService::class)->get('campus_verification_enabled')) {
            return;
        }

        try {
            $recipient->notify($notification);
        } catch (Throwable $exception) {
            report($exception);
        }
    }
}
