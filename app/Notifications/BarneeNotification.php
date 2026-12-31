<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;
use NotificationChannels\WebPush\WebPushChannel;
use NotificationChannels\WebPush\WebPushMessage;

/**
 * Shared behaviour for every Barnee notification.
 *
 * Push copy is deliberately generic: it never contains a name, a message body
 * or any other detail that could show on a locked screen. The in-app copy is
 * just as discreet, and every item links to the page where the detail lives.
 */
abstract class BarneeNotification extends Notification implements ShouldQueue
{
    use Queueable;

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        $channels = ['database'];

        if (filled(config('webpush.vapid.public_key'))) {
            $channels[] = WebPushChannel::class;
        }

        return $channels;
    }

    /**
     * @return array{title: string, body: string, url: string, icon: string, tag: string}
     */
    public function toArray(object $notifiable): array
    {
        return [
            'title' => $this->title(),
            'body' => $this->body(),
            'url' => $this->url(),
            'icon' => $this->icon(),
            'tag' => $this->tag(),
        ];
    }

    public function toWebPush(object $notifiable, Notification $notification): WebPushMessage
    {
        return (new WebPushMessage)
            ->title($this->title())
            ->body($this->body())
            ->icon('/icons/icon-192.png')
            ->badge('/logo/barnee-mark-transparent.png')
            ->data(['url' => $this->url()])
            ->options(['TTL' => 3600]);
    }

    abstract protected function title(): string;

    abstract protected function body(): string;

    abstract protected function url(): string;

    abstract protected function icon(): string;

    protected function tag(): string
    {
        return 'barnee';
    }
}
