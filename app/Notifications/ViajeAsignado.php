<?php

namespace App\Notifications;

use App\Models\Viaje;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

class ViajeAsignado extends Notification
{
    use Queueable;

    public function __construct(
        public readonly Viaje $viaje,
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
        $viaje = $this->viaje;
        $fecha = $viaje->fecha_agendada?->format('d/m/Y');

        return [
            'type' => 'viaje_asignado',
            'title' => 'Nuevo viaje asignado',
            'message' => $fecha
                ? "Se te asignó el viaje {$viaje->code} para el {$fecha}."
                : "Se te asignó el viaje {$viaje->code}.",
            'viaje_id' => $viaje->id,
            'viaje_code' => $viaje->code,
            'action' => [
                'route' => '/viajes/[id]',
                'params' => [
                    'id' => (string) $viaje->id,
                ],
            ],
        ];
    }
}
