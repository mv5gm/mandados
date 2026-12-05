<?php

namespace App\Actions;

use App\Models\HistorialEstadoPedido;
use App\Models\Pago;
use App\Models\Pedido;
use App\Models\TasaCambio;
use App\Models\User;
use App\Models\Viaje;
use App\Support\MetodosPagoEmpresa;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Registra la entrega de un pedido y uno o varios pagos a las cuentas de la empresa.
 */
final class RegistrarEntregaPedido
{
    /**
     * @param  array<int, array{metodo: string, monto: mixed, referencia?: mixed, banco?: mixed, telefono_pagante?: mixed}>  $pagos
     * @return array{
     *     pedido: array<string, mixed>,
     *     pagos: array<int, array<string, mixed>>,
     *     total_pagado_usd: string,
     *     saldo_usd: string
     * }
     */
    public function handle(
        Viaje $viaje,
        Pedido $pedido,
        User $user,
        array $pagos,
        bool $marcarEntregado,
    ): array {
        return DB::transaction(function () use ($viaje, $pedido, $user, $pagos, $marcarEntregado): array {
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

            $saldo = round((float) $pedido->total_usd - $this->pagadoUsd($pedido), 2);

            if ($pagos === [] && $saldo > 0.01) {
                throw ValidationException::withMessages([
                    'pagos' => 'Debes registrar al menos un pago para cubrir el saldo del pedido.',
                ]);
            }

            $tasa = $this->tasaCambio();
            $normalizados = $this->normalizarPagos($pagos, $tasa);
            $suma = round(array_sum(array_column($normalizados, 'monto_usd')), 2);

            if ($pagos !== [] && abs($suma - $saldo) > 0.02) {
                throw ValidationException::withMessages([
                    'pagos' => sprintf(
                        'La suma de los pagos debe ser igual al saldo pendiente (%s USD). Registraste %s USD.',
                        $this->money($saldo),
                        $this->money($suma),
                    ),
                ]);
            }

            $creados = [];

            foreach ($normalizados as $normalizado) {
                $creados[] = Pago::query()->create([
                    'pedido_id' => $pedido->id,
                    'cliente_id' => $pedido->cliente_id,
                    'metodo' => $normalizado['metodo'],
                    'moneda' => $normalizado['moneda'],
                    'monto' => $normalizado['monto'],
                    'tasa' => $normalizado['tasa'],
                    'monto_usd' => $normalizado['monto_usd'],
                    'referencia' => $normalizado['referencia'],
                    'banco' => $normalizado['banco'],
                    'telefono_pagante' => $normalizado['telefono_pagante'],
                    'estado' => Pago::ESTADO_ENVIADO,
                ]);
            }

            if ($marcarEntregado && $pedido->estado !== Pedido::STATUS_DELIVERED) {
                $pedido->estado = Pedido::STATUS_DELIVERED;
                $pedido->entregado_el = now();
                $pedido->save();

                HistorialEstadoPedido::query()->create([
                    'pedido_id' => $pedido->id,
                    'estado' => Pedido::STATUS_DELIVERED,
                    'notes' => 'Entrega registrada desde la app del conductor.',
                    'cambiado_por' => $user->id,
                ]);
            }

            if ($pagos !== []) {
                $pedido->estado_pago = Pedido::PAYMENT_SUBMITTED;
                $pedido->save();
            }

            $pedido->refresh();

            return [
                'pedido' => [
                    'id' => $pedido->id,
                    'code' => $pedido->code,
                    'estado' => $pedido->estado,
                    'estado_pago' => $pedido->estado_pago,
                    'entregado_el' => $pedido->entregado_el?->toIso8601String(),
                    'total_usd' => $this->money((float) $pedido->total_usd),
                    'total_pagado_usd' => $this->money($this->pagadoUsd($pedido)),
                    'saldo_usd' => $this->money(
                        round((float) $pedido->total_usd - $this->pagadoUsd($pedido), 2),
                    ),
                ],
                'pagos' => array_map(fn (Pago $pago): array => [
                    'id' => $pago->id,
                    'metodo' => $pago->metodo,
                    'moneda' => $pago->moneda,
                    'monto' => $this->money((float) $pago->monto),
                    'monto_usd' => $this->money((float) $pago->monto_usd),
                    'referencia' => $pago->referencia,
                    'estado' => $pago->estado,
                ], $creados),
                'total_pagado_usd' => $this->money($this->pagadoUsd($pedido)),
                'saldo_usd' => $this->money(
                    round((float) $pedido->total_usd - $this->pagadoUsd($pedido), 2),
                ),
            ];
        });
    }

    private function pagadoUsd(Pedido $pedido): float
    {
        return (float) $pedido->pagos()
            ->whereNotIn('estado', [Pago::ESTADO_RECHAZADO, Pago::ESTADO_REEMBOLSADO])
            ->sum('monto_usd');
    }

    private function tasaCambio(): ?float
    {
        $tasa = TasaCambio::actual('USD')?->tasa;

        return $tasa === null ? null : (float) $tasa;
    }

    /**
     * @param  array<int, array{metodo: string, monto: mixed, referencia?: mixed, banco?: mixed, telefono_pagante?: mixed}>  $pagos
     * @return array<int, array{
     *     metodo: string,
     *     moneda: string,
     *     monto: float,
     *     tasa: float,
     *     monto_usd: float,
     *     referencia: string|null,
     *     banco: string|null,
     *     telefono_pagante: string|null
     * }>
     */
    private function normalizarPagos(array $pagos, ?float $tasaCambio): array
    {
        $normalizados = [];

        foreach ($pagos as $index => $pago) {
            $metodo = MetodosPagoEmpresa::find((string) $pago['metodo']);

            if ($metodo === null) {
                throw ValidationException::withMessages([
                    "pagos.{$index}.metodo" => 'Selecciona un método de pago de la empresa.',
                ]);
            }

            $moneda = $metodo['moneda'];
            $monto = round((float) $pago['monto'], 2);

            if ($moneda === 'VES') {
                if ($tasaCambio === null || $tasaCambio <= 0) {
                    throw ValidationException::withMessages([
                        'pagos' => 'No hay una tasa de cambio activa para convertir el pago en Bs.',
                    ]);
                }

                $tasa = $tasaCambio;
                $montoUsd = round($monto / $tasa, 2);
            } else {
                $tasa = 1.0;
                $montoUsd = $monto;
            }

            $referencia = $this->texto($pago['referencia'] ?? null);
            $banco = $this->texto($pago['banco'] ?? null);
            $telefono = $this->texto($pago['telefono_pagante'] ?? null);

            if ($metodo['referencia_requerida'] && $referencia === null) {
                throw ValidationException::withMessages([
                    "pagos.{$index}.referencia" => 'La referencia de la transacción es obligatoria.',
                ]);
            }

            $normalizados[] = [
                'metodo' => (string) $pago['metodo'],
                'moneda' => $moneda,
                'monto' => $monto,
                'tasa' => $tasa,
                'monto_usd' => $montoUsd,
                'referencia' => $referencia,
                'banco' => $banco,
                'telefono_pagante' => $telefono,
            ];
        }

        return $normalizados;
    }

    private function texto(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $value = trim($value);

        return $value === '' ? null : $value;
    }

    private function money(float $value): string
    {
        return number_format($value, 2, '.', '');
    }
}
