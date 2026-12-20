<?php

namespace App\Notifications;

use App\Models\Conductor;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

class ConductorAprobado extends Notification
{
    use Queueable;

    public function __construct(
        public readonly Conductor $conductor,
    ) {}

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return [
            'type' => 'conductor_aprobado',
            'title' => 'Cuenta aprobada',
            'message' => 'Tu cuenta de conductor fue aprobada. Ya puedes usar Mandados Paria.',
            'conductor_id' => $this->conductor->id,
            'action' => [
                'route' => '/home',
                'params' => [],
            ],
        ];
    }
}
