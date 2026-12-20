<?php

namespace App\Notifications;

use App\Models\Pago;
use App\Models\Pedido;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

class PagoPedidoReportado extends Notification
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
        $viajeId = $pedido->viaje_id;

        return [
            'type' => 'pago_pedido_reportado',
            'title' => 'Pago reportado',
            'message' => sprintf(
                'El cliente reportó un pago de $%s para el pedido %s. Confirma la recepción.',
                number_format((float) $this->pago->monto_usd, 2, '.', ''),
                $pedido->code,
            ),
            'pedido_id' => $pedido->id,
            'pedido_code' => $pedido->code,
            'viaje_id' => $viajeId,
            'pago_id' => $this->pago->id,
            'monto_usd' => number_format((float) $this->pago->monto_usd, 2, '.', ''),
            // Ruta de app para el conductor: pantalla de entrega/verificación del pedido.
            'action' => $viajeId
                ? [
                    'route' => '/viajes/[id]/pedidos/[pedidoId]/entrega',
                    'params' => [
                        'id' => (string) $viajeId,
                        'pedidoId' => (string) $pedido->id,
                    ],
                ]
                : [
                    'route' => '/pedidos/[id]',
                    'params' => [
                        'id' => (string) $pedido->id,
                    ],
                ],
        ];
    }
}
