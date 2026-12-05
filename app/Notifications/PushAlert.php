<?php

namespace App\Notifications;

use Illuminate\Notifications\Notification;
use NotificationChannels\WebPush\WebPushChannel;
use NotificationChannels\WebPush\WebPushMessage;

/** Copie d'une alerte envoyée aux appareils abonnés, même application fermée. */
class PushAlert extends Notification
{
    public function __construct(public string $title, public string $body) {}

    public function via(object $notifiable): array
    {
        return [WebPushChannel::class];
    }

    public function toWebPush(object $notifiable, Notification $notification): WebPushMessage
    {
        return (new WebPushMessage)
            ->title($this->title)
            ->body($this->body)
            ->icon('/favicon-192.png')
            ->badge('/favicon-192.png')
            ->lang('fr')
            ->data(['url' => '/notifications'])
            ->options(['TTL' => 3600, 'urgency' => 'high']);
    }
}
