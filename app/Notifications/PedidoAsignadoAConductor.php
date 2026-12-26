<?php

namespace App\Notifications;

use App\Models\Pedido;
use App\Models\Viaje;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

class PedidoAsignadoAConductor extends Notification
{
    use Queueable;

    public function __construct(
        public readonly Pedido $pedido,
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
        return [
            'type' => 'pedido_asignado_conductor',
            'title' => 'Pedido asignado',
            'message' => 'Su pedido fue asignado a un conductor.',
            'pedido_id' => $this->pedido->id,
            'pedido_code' => $this->pedido->code,
            'viaje_id' => $this->viaje->id,
            'viaje_code' => $this->viaje->code,
            'action' => [
                'route' => '/pedidos/[id]',
                'params' => [
                    'id' => (string) $this->pedido->id,
                ],
            ],
        ];
    }
}
