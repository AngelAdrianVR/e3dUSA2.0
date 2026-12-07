<?php

namespace App\Support;

use App\Models\User;

/**
 * Datos mínimos del usuario que origina una notificación.
 * El frontend los usa para mostrar el avatar estilo Facebook.
 */
class NotificationActor
{
    public static function from(?User $user): ?array
    {
        if (! $user) {
            return null;
        }

        return [
            'name' => $user->name,
            'avatar_url' => $user->profile_photo_url,
        ];
    }
}
