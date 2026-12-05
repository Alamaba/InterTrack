<?php

namespace App\Notifications;

use Illuminate\Notifications\Notification;

class DepartureAlert extends Notification
{
    public function __construct(public string $title, public string $body, public string $route, public string $tone = 'info') {}

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toArray(object $notifiable): array
    {
        return ['title' => $this->title, 'body' => $this->body, 'route' => $this->route, 'tone' => $this->tone];
    }
}
