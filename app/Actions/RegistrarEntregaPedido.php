<?php

namespace App\Actions;

use App\Models\HistorialEstadoPedido;
use App\Models\Pago;
use App\Models\Pedido;
use App\Models\User;
use App\Models\Viaje;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Marca un pedido como entregado. El registro de pagos es independiente y se
 * realiza con el endpoint de pagos del pedido, por lo que un pago puede
 * registrarse antes o después de la entrega.
 */
final class RegistrarEntregaPedido
{
    /**
     * @return array{
     *     pedido: array<string, mixed>,
     *     total_pagado_usd: string,
     *     saldo_usd: string
     * }
     */
    public function handle(Viaje $viaje, Pedido $pedido, User $user): array
    {
        return DB::transaction(function () use ($viaje, $pedido, $user): array {
            /** @var Pedido $pedido */
            $pedido = Pedido::query()->whereKey($pedido->id)->lockForUpdate()->firstOrFail();

            abort_unless(
                (int) $pedido->viaje_id === $viaje->id,
                404,
                'El pedido no pertenece a este viaje.',
            );

            if ($pedido->estado === Pedido::STATUS_CANCELLED) {
                throw ValidationException::withMessages([
                    'pedido' => 'No se puede registrar la entrega de un pedido cancelado.',
                ]);
            }

            if ($pedido->estado === Pedido::STATUS_DELIVERED) {
                throw ValidationException::withMessages([
                    'pedido' => 'Este pedido ya fue registrado como entregado.',
                ]);
            }

            $pedido->estado = Pedido::STATUS_DELIVERED;
            $pedido->entregado_el = now();
            $pedido->save();

            HistorialEstadoPedido::query()->create([
                'pedido_id' => $pedido->id,
                'estado' => Pedido::STATUS_DELIVERED,
                'notes' => 'Entrega registrada desde la app del conductor.',
                'cambiado_por' => $user->id,
            ]);

            $this->marcarViajeEnProgreso($viaje);

            $pedido->refresh();

            $pagado = $this->pagadoUsd($pedido);
            $saldo = round(max(0, (float) $pedido->total_usd - $pagado), 2);

            return [
                'pedido' => [
                    'id' => $pedido->id,
                    'code' => $pedido->code,
                    'estado' => $pedido->estado,
                    'estado_pago' => $pedido->estado_pago,
                    'entregado_el' => $pedido->entregado_el?->toIso8601String(),
                    'total_usd' => $this->money((float) $pedido->total_usd),
                    'total_pagado_usd' => $this->money($pagado),
                    'saldo_usd' => $this->money($saldo),
                ],
                'total_pagado_usd' => $this->money($pagado),
                'saldo_usd' => $this->money($saldo),
            ];
        });
    }

    private function pagadoUsd(Pedido $pedido): float
    {
        return round((float) $pedido->pagos()
            ->whereNotIn('estado', [Pago::ESTADO_RECHAZADO, Pago::ESTADO_REEMBOLSADO])
            ->sum('monto_usd'), 2);
    }

    private function money(float $value): string
    {
        return number_format($value, 2, '.', '');
    }

    /**
     * Al registrar actividad real sobre un pedido (entrega), el viaje pasa a
     * "en progreso" si aún estaba abierto/asignado.
     */
    private function marcarViajeEnProgreso(Viaje $viaje): void
    {
        if (! in_array($viaje->estado, [Viaje::ESTADO_ABIERTO, Viaje::ESTADO_ASIGNADO], true)) {
            return;
        }

        $viaje->estado = Viaje::ESTADO_EN_PROGRESO;
        if ($viaje->asignado_el === null) {
            $viaje->asignado_el = now();
        }
        $viaje->save();
    }
}
