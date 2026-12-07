<?php

namespace App\Notifications;

use App\Models\User;
use App\Support\NotificationActor;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

class TestNotification extends Notification
{
    use Queueable;

    public function __construct(protected User $actor)
    {
    }

    /**
     * Get the notification's delivery channels.
     */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /**
     * Get the array representation of the notification.
     */
    public function toArray(object $notifiable): array
    {
        return [
            'title' => 'Notificación de prueba',
            'type' => 'test',
            'url' => route('notifications.index', [], false),
            'message' => 'Notificación de prueba.',
            'icon' => 'fa-solid fa-wand-magic-sparkles',
            'actor' => NotificationActor::from($this->actor),
        ];
    }
}
