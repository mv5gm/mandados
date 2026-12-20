<?php

namespace App\Notifications;

use App\Models\MensajePedido;
use App\Models\Pedido;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

class MensajePedidoRecibido extends Notification
{
    use Queueable;

    public function __construct(
        public readonly Pedido $pedido,
        public readonly MensajePedido $mensaje,
        public readonly User $remitente,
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
        $preview = $this->mensaje->mensaje;
        if (! $preview) {
            $preview = 'Te envió una imagen.';
        }

        return [
            'type' => 'mensaje_pedido',
            'title' => 'Nuevo mensaje del pedido',
            'message' => $this->remitente->name.': '.$preview,
            'pedido_id' => $this->pedido->id,
            'pedido_code' => $this->pedido->code,
            'viaje_id' => $this->pedido->viaje_id,
            'mensaje_id' => $this->mensaje->id,
            'action' => [
                'route' => '/pedidos/[id]',
                'params' => [
                    'id' => (string) $this->pedido->id,
                    'chat' => '1',
                ],
            ],
        ];
    }
}
