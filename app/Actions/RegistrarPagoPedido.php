<?php

namespace App\Actions;

use App\Models\MetodoPago;
use App\Models\Pago;
use App\Models\Pedido;
use App\Models\TasaCambio;
use App\Models\User;
use App\Models\Viaje;
use App\Notifications\PagoPedidoConfirmado;
use App\Notifications\PagoPedidoReportado;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Registra, confirma o rechaza pagos individuales de un pedido.
 *
 * - El cliente registra el pago reportado: queda en estado "enviado".
 * - El conductor asignado lo confirma: pasa a "verificado".
 * - El conductor también puede registrar directamente un pago recibido
 *   (por ejemplo efectivo), quedando verificado de inmediato.
 */
final class RegistrarPagoPedido
{
    /**
     * @return array{pago: Pago, estado_pago: string, total_pagado_usd: string, saldo_usd: string}
     */
    public function registrar(
        Pedido $pedido,
        User $user,
        MetodoPago $metodo,
        ?float $montoUsdSolicitado,
        ?string $referencia,
        bool $confirmado,
    ): array {
        return DB::transaction(function () use ($pedido, $user, $metodo, $montoUsdSolicitado, $referencia, $confirmado): array {
            /** @var Pedido $pedido */
            $pedido = Pedido::query()->whereKey($pedido->id)->lockForUpdate()->firstOrFail();
            $pedido->loadMissing('viaje');

            if ($pedido->estado === Pedido::STATUS_CANCELLED) {
                throw ValidationException::withMessages([
                    'pedido' => 'No se pueden registrar pagos de un pedido cancelado.',
                ]);
            }

            $conductorId = $pedido->viaje?->conductor_id;

            if ($conductorId === null) {
                throw ValidationException::withMessages([
                    'pedido' => 'El pedido aún no tiene un conductor asignado para recibir pagos.',
                ]);
            }

            if (
                $metodo->es_empresa
                || ! $metodo->activo
                || (int) $metodo->conductor_id !== (int) $conductorId
            ) {
                throw ValidationException::withMessages([
                    'metodo_id' => 'Selecciona un método de pago válido del conductor.',
                ]);
            }

            $saldo = $this->saldoUsd($pedido);

            if ($saldo <= 0.01) {
                throw ValidationException::withMessages([
                    'pagos' => 'El pedido ya no tiene saldo pendiente por pagar.',
                ]);
            }

            $referencia = $this->texto($referencia);

            if ($metodo->referencia_requerida && $referencia === null) {
                throw ValidationException::withMessages([
                    'referencia' => 'La referencia de la transacción es obligatoria para este método.',
                ]);
            }

            $montoUsd = $montoUsdSolicitado !== null
                ? round($montoUsdSolicitado, 2)
                : $saldo;

            if ($montoUsd <= 0.01) {
                throw ValidationException::withMessages([
                    'monto' => 'El monto debe ser mayor a cero.',
                ]);
            }

            if ($montoUsd - $saldo > 0.01) {
                throw ValidationException::withMessages([
                    'monto' => 'El monto no puede ser mayor al saldo pendiente.',
                ]);
            }

            $tasa = $this->tasaCambio();
            $moneda = $metodo->moneda;

            if ($moneda === 'VES') {
                if ($tasa === null || $tasa <= 0) {
                    throw ValidationException::withMessages([
                        'pagos' => 'No hay una tasa de cambio activa para convertir el pago en Bs.',
                    ]);
                }

                $monto = round($montoUsd * $tasa, 2);
                $tasaAplicada = $tasa;
            } else {
                $monto = $montoUsd;
                $tasaAplicada = 1.0;
            }

            $pago = Pago::query()->create([
                'pedido_id' => $pedido->id,
                'cliente_id' => $pedido->cliente_id,
                'metodo' => $metodo->tipo,
                'moneda' => $moneda,
                'monto' => $monto,
                'tasa' => $tasaAplicada,
                'monto_usd' => $montoUsd,
                'referencia' => $referencia,
                'banco' => $metodo->banco,
                'telefono_pagante' => null,
                'estado' => $confirmado ? Pago::ESTADO_VERIFICADO : Pago::ESTADO_ENVIADO,
                'verificado_por' => $confirmado ? $user->id : null,
                'verificado_el' => $confirmado ? now() : null,
            ]);

            $this->sincronizarEstadoPago($pedido);

            // Si el pago lo reporta el cliente, notificar al conductor asignado
            // para que confirme la recepción desde la pantalla de entrega.
            if (! $confirmado) {
                $this->notificarConductorPagoReportado($pedido, $pago);
            }

            return $this->resultado($pedido, $pago);
        });
    }

    /**
     * El conductor confirma que recibió el pago reportado por el cliente.
     *
     * @return array{pago: Pago, estado_pago: string, total_pagado_usd: string, saldo_usd: string}
     */
    public function confirmar(Pedido $pedido, Pago $pago, User $user): array
    {
        return DB::transaction(function () use ($pedido, $pago, $user): array {
            /** @var Pedido $pedido */
            $pedido = Pedido::query()->whereKey($pedido->id)->lockForUpdate()->firstOrFail();
            /** @var Pago $pago */
            $pago = Pago::query()->whereKey($pago->id)->lockForUpdate()->firstOrFail();

            $this->asegurarPagoDelPedido($pedido, $pago);

            if (in_array($pago->estado, [Pago::ESTADO_RECHAZADO, Pago::ESTADO_REEMBOLSADO], true)) {
                throw ValidationException::withMessages([
                    'pago' => 'No se puede confirmar un pago rechazado o reembolsado.',
                ]);
            }

            $cambioAConfirmado = $pago->estado !== Pago::ESTADO_VERIFICADO;

            if ($cambioAConfirmado) {
                $pago->estado = Pago::ESTADO_VERIFICADO;
                $pago->verificado_por = $user->id;
                $pago->verificado_el = now();
                $pago->motivo_rechazo = null;
                $pago->save();
                $this->sincronizarEstadoPago($pedido);
            }

            // Cuando el conductor confirma el pago reportado por el cliente,
            // avisar al cliente para que vea el estado actualizado del pedido.
            if ($cambioAConfirmado) {
                $this->notificarClientePagoConfirmado($pedido, $pago->fresh() ?? $pago);
            }

            return $this->resultado($pedido, $pago);
        });
    }

    /**
     * El conductor rechaza un pago reportado que no pudo verificar.
     *
     * @return array{pago: Pago, estado_pago: string, total_pagado_usd: string, saldo_usd: string}
     */
    public function rechazar(Pedido $pedido, Pago $pago, User $user, ?string $motivo = null): array
    {
        return DB::transaction(function () use ($pedido, $pago, $user, $motivo): array {
            /** @var Pedido $pedido */
            $pedido = Pedido::query()->whereKey($pedido->id)->lockForUpdate()->firstOrFail();
            /** @var Pago $pago */
            $pago = Pago::query()->whereKey($pago->id)->lockForUpdate()->firstOrFail();

            $this->asegurarPagoDelPedido($pedido, $pago);

            if (! in_array($pago->estado, [Pago::ESTADO_PENDIENTE, Pago::ESTADO_ENVIADO], true)) {
                throw ValidationException::withMessages([
                    'pago' => 'Solo se pueden rechazar pagos pendientes de confirmación.',
                ]);
            }

            $pago->estado = Pago::ESTADO_RECHAZADO;
            $pago->motivo_rechazo = $this->texto($motivo);
            $pago->verificado_por = $user->id;
            $pago->verificado_el = now();
            $pago->save();
            $this->sincronizarEstadoPago($pedido);

            return $this->resultado($pedido, $pago);
        });
    }

    private function asegurarPagoDelPedido(Pedido $pedido, Pago $pago): void
    {
        abort_unless(
            (int) $pago->pedido_id === (int) $pedido->id,
            404,
            'El pago no pertenece a este pedido.',
        );
    }

    private function sincronizarEstadoPago(Pedido $pedido): void
    {
        $pagos = $pedido->pagos()->get();

        $validos = $pagos->filter(
            fn (Pago $pago): bool => ! in_array($pago->estado, [
                Pago::ESTADO_RECHAZADO,
                Pago::ESTADO_REEMBOLSADO,
            ], true),
        );
        $verificados = $validos->filter(
            fn (Pago $pago): bool => $pago->estado === Pago::ESTADO_VERIFICADO,
        );

        $total = round((float) $pedido->total_usd, 2);
        $pagado = round((float) $validos->sum(fn (Pago $pago): float => (float) $pago->monto_usd), 2);
        $verificado = round((float) $verificados->sum(fn (Pago $pago): float => (float) $pago->monto_usd), 2);

        if ($total > 0.01 && $pagado + 0.02 >= $total && $verificado + 0.02 >= $total) {
            $estado = Pedido::PAYMENT_VERIFIED;
        } elseif ($validos->isNotEmpty()) {
            $estado = Pedido::PAYMENT_SUBMITTED;
        } else {
            $estado = Pedido::PAYMENT_PENDING;
        }

        $pedido->estado_pago = $estado;
        $pedido->save();

        $this->marcarViajeEnProgreso($pedido);
    }

    /**
     * Al registrar actividad real sobre un pedido (pago), el viaje pasa a
     * "en progreso" si aún estaba abierto/asignado.
     */
    private function marcarViajeEnProgreso(Pedido $pedido): void
    {
        $viaje = $pedido->relationLoaded('viaje')
            ? $pedido->viaje
            : $pedido->viaje()->first();

        if ($viaje === null) {
            return;
        }

        if (! in_array($viaje->estado, [Viaje::ESTADO_ABIERTO, Viaje::ESTADO_ASIGNADO], true)) {
            return;
        }

        $viaje->estado = Viaje::ESTADO_EN_PROGRESO;
        if ($viaje->asignado_el === null) {
            $viaje->asignado_el = now();
        }
        $viaje->save();
    }

    private function saldoUsd(Pedido $pedido): float
    {
        $pagado = (float) $pedido->pagos()
            ->whereNotIn('estado', [Pago::ESTADO_RECHAZADO, Pago::ESTADO_REEMBOLSADO])
            ->sum('monto_usd');

        return round(max(0, (float) $pedido->total_usd - $pagado), 2);
    }

    private function tasaCambio(): ?float
    {
        $tasa = TasaCambio::actual('USD')?->tasa;

        return $tasa === null ? null : (float) $tasa;
    }

    private function texto(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $value = trim($value);

        return $value === '' ? null : $value;
    }

    /**
     * Notifica al conductor asignado cuando el cliente reporta un pago.
     * La notificación incluye la ruta de la app para abrir el pedido pagado.
     */
    private function notificarConductorPagoReportado(Pedido $pedido, Pago $pago): void
    {
        $pedido->loadMissing('viaje.conductor.user');

        $conductorUser = $pedido->viaje?->conductor?->user;

        if (! $conductorUser instanceof User) {
            return;
        }

        // Evitar ruido si por algún caso el mismo usuario reporta y recibe.
        if ((int) $conductorUser->id === (int) $pago->cliente_id) {
            return;
        }

        $conductorUser->notify(new PagoPedidoReportado($pedido, $pago));

        $viajeId = $pedido->viaje_id;
        $action = $viajeId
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
            ];

        app(\App\Services\ExpoPushService::class)->send(
            $conductorUser->tokensDispositivo()->get(['id', 'token', 'plataforma']),
            'Pago recibido',
            'El cliente ha realizado un pago.',
            [
                'type' => 'pago_pedido_reportado',
                'pedido_id' => $pedido->id,
                'pedido_code' => $pedido->code,
                'viaje_id' => $viajeId,
                'pago_id' => $pago->id,
                'action' => $action,
            ],
        );
    }

    /**
     * Notifica al cliente cuando el conductor confirma la recepción del pago.
     */
    private function notificarClientePagoConfirmado(Pedido $pedido, Pago $pago): void
    {
        $pedido->loadMissing('cliente');

        $cliente = $pedido->cliente;

        if (! $cliente instanceof User) {
            return;
        }

        $cliente->notify(new PagoPedidoConfirmado($pedido, $pago));
    }

    /**
     * @return array{pago: Pago, estado_pago: string, total_pagado_usd: string, saldo_usd: string}
     */
    private function resultado(Pedido $pedido, Pago $pago): array
    {
        $pedido->refresh();

        return [
            'pago' => $pago->fresh(),
            'estado_pago' => $pedido->estado_pago,
            'total_pagado_usd' => $this->money((float) $pedido->total_usd - $this->saldoUsd($pedido)),
            'saldo_usd' => $this->money($this->saldoUsd($pedido)),
        ];
    }

    private function money(float $value): string
    {
        return number_format($value, 2, '.', '');
    }
}
