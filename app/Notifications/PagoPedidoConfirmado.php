<?php

namespace App\Notifications;

use App\Models\Pago;
use App\Models\Pedido;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

class PagoPedidoConfirmado extends Notification
{
    use Queueable;

    public function __construct(
        public readonly Pedido $pedido,
        public readonly Pago $pago,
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
        $pedido = $this->pedido;

        return [
            'type' => 'pago_pedido_confirmado',
            'title' => 'Pago confirmado',
            'message' => sprintf(
                'El conductor confirmó tu pago de $%s para el pedido %s.',
                number_format((float) $this->pago->monto_usd, 2, '.', ''),
                $pedido->code,
            ),
            'pedido_id' => $pedido->id,
            'pedido_code' => $pedido->code,
            'viaje_id' => $pedido->viaje_id,
            'pago_id' => $this->pago->id,
            'monto_usd' => number_format((float) $this->pago->monto_usd, 2, '.', ''),
            'action' => [
                'route' => '/pedidos/[id]',
                'params' => [
                    'id' => (string) $pedido->id,
                ],
            ],
        ];
    }
}
