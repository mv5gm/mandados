<?php

namespace App\Http\Controllers\Api;

use App\Actions\RegistrarPagoPedido;
use App\Http\Controllers\Controller;
use App\Models\MetodoPago;
use App\Models\Pago;
use App\Models\Pedido;
use App\Models\User;
use App\Support\Roles;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class PagoPedidoController extends Controller
{
    public function __construct(private readonly RegistrarPagoPedido $registrar) {}

    /**
     * Información para registrar o confirmar el pago de un pedido:
     * métodos de pago activos del conductor asignado, datos para copiar,
     * pagos registrados y saldo pendiente.
     */
    public function show(Request $request, Pedido $pedido): JsonResponse
    {
        $this->ensurePuedeVer($request, $pedido);

        $pedido->loadMissing(['viaje:id,code,conductor_id', 'viaje.conductor:id,usuario_id', 'viaje.conductor.user:id,name']);

        $pagos = $pedido->pagos()->latest('id')->get();
        $conductorId = $pedido->viaje?->conductor_id;
        $conductorNombre = $pedido->viaje?->conductor?->user?->name;
        $user = $request->user();

        $esConductorAsignado = $this->esConductorAsignado($user, $pedido);
        $esClienteDueno = $this->esClienteDueno($user, $pedido);

        $metodos = [];

        if ($conductorId !== null) {
            $metodos = MetodoPago::query()
                ->with('tipoMetodoPago')
                ->where('es_empresa', false)
                ->where('conductor_id', $conductorId)
                ->activo()
                ->orderByDesc('predeterminado')
                ->orderBy('nombre')
                ->get()
                ->map(fn (MetodoPago $metodo): array => $this->payloadMetodo($metodo))
                ->values()
                ->all();
        }

        return response()->json([
            'pedido' => $this->payloadPedido($pedido, $pagos, $conductorNombre),
            'metodos' => $metodos,
            'pagos' => $pagos->map(fn (Pago $pago): array => $this->payloadPago($pago))->values()->all(),
            'es_cliente' => $esClienteDueno,
            'es_conductor' => $esConductorAsignado,
            'puede_registrar_pago' => ($esClienteDueno || $esConductorAsignado)
                && $this->puedeRegistrarPago($pedido, $pagos, $conductorId),
            'puede_confirmar_pago' => $esConductorAsignado,
        ]);
    }

    /**
     * Registra un pago del pedido.
     *
     * El cliente lo reporta (queda enviado, pendiente de confirmación);
     * el conductor asignado lo registra como recibido (queda verificado).
     */
    public function store(Request $request, Pedido $pedido): JsonResponse
    {
        $user = $request->user();
        $pedido->loadMissing('viaje');

        $esConductorAsignado = $this->esConductorAsignado($user, $pedido);
        $esClienteDueno = $this->esClienteDueno($user, $pedido);

        abort_unless(
            $esConductorAsignado || $esClienteDueno,
            403,
            'Solo el cliente o el conductor asignado pueden registrar pagos de este pedido.',
        );

        $validated = $request->validate([
            'metodo_id' => ['required', 'integer'],
            'monto' => ['nullable', 'numeric', 'min:0.01'],
            'referencia' => ['nullable', 'string', 'max:60'],
        ], [
            'metodo_id.required' => 'Selecciona el método de pago con el que pagaste.',
            'metodo_id.integer' => 'El método de pago seleccionado no es válido.',
            'monto.numeric' => 'El monto debe ser un número válido.',
            'monto.min' => 'El monto debe ser mayor a cero.',
            'referencia.max' => 'La referencia no puede superar los 60 caracteres.',
        ]);

        $conductorId = $pedido->viaje?->conductor_id;

        if ($conductorId === null) {
            throw ValidationException::withMessages([
                'pedido' => 'El pedido aún no tiene un conductor asignado para recibir pagos.',
            ]);
        }

        $metodo = MetodoPago::query()
            ->with('tipoMetodoPago')
            ->where('es_empresa', false)
            ->where('conductor_id', $conductorId)
            ->whereKey((int) $validated['metodo_id'])
            ->activo()
            ->first();

        if ($metodo === null) {
            throw ValidationException::withMessages([
                'metodo_id' => 'Selecciona un método de pago válido del conductor.',
            ]);
        }

        $resultado = $this->registrar->registrar(
            $pedido,
            $user,
            $metodo,
            isset($validated['monto']) ? (float) $validated['monto'] : null,
            $validated['referencia'] ?? null,
            $esConductorAsignado,
        );

        return response()->json([
            'message' => $esConductorAsignado
                ? 'Pago recibido registrado correctamente.'
                : 'Pago registrado correctamente. El conductor debe confirmar la recepción.',
            'pago' => $this->payloadPago($resultado['pago']),
            'estado_pago' => $resultado['estado_pago'],
            'total_pagado_usd' => $resultado['total_pagado_usd'],
            'saldo_usd' => $resultado['saldo_usd'],
        ], 201);
    }

    /**
     * El conductor asignado confirma que recibió el pago reportado por el cliente.
     */
    public function confirmar(Request $request, Pedido $pedido, Pago $pago): JsonResponse
    {
        $this->ensureConductorAsignado($request, $pedido);
        abort_unless((int) $pago->pedido_id === (int) $pedido->id, 404, 'El pago no pertenece a este pedido.');

        $resultado = $this->registrar->confirmar($pedido, $pago, $request->user());

        return response()->json([
            'message' => 'Recepción del pago confirmada correctamente.',
            'pago' => $this->payloadPago($resultado['pago']),
            'estado_pago' => $resultado['estado_pago'],
            'total_pagado_usd' => $resultado['total_pagado_usd'],
            'saldo_usd' => $resultado['saldo_usd'],
        ]);
    }

    /**
     * El conductor asignado rechaza un pago reportado que no pudo verificar.
     */
    public function rechazar(Request $request, Pedido $pedido, Pago $pago): JsonResponse
    {
        $this->ensureConductorAsignado($request, $pedido);
        abort_unless((int) $pago->pedido_id === (int) $pedido->id, 404, 'El pago no pertenece a este pedido.');

        $validated = $request->validate([
            'motivo' => ['nullable', 'string', 'max:255'],
        ]);

        $resultado = $this->registrar->rechazar(
            $pedido,
            $pago,
            $request->user(),
            $validated['motivo'] ?? null,
        );

        return response()->json([
            'message' => 'Pago rechazado. El cliente podrá registrar un nuevo pago.',
            'pago' => $this->payloadPago($resultado['pago']),
            'estado_pago' => $resultado['estado_pago'],
            'total_pagado_usd' => $resultado['total_pagado_usd'],
            'saldo_usd' => $resultado['saldo_usd'],
        ]);
    }

    private function ensurePuedeVer(Request $request, Pedido $pedido): void
    {
        $user = $request->user();

        if (Roles::isColector($user)) {
            return;
        }

        if (Roles::isConductor($user)) {
            abort_unless(
                $this->esConductorAsignado($user, $pedido),
                403,
                'Este pedido no está asignado a tu conductor.',
            );

            return;
        }

        abort_unless(
            $this->esClienteDueno($user, $pedido),
            403,
            'Este pedido no pertenece a tu cuenta.',
        );
    }

    private function ensureConductorAsignado(Request $request, Pedido $pedido): void
    {
        $pedido->loadMissing('viaje');

        abort_unless(
            $this->esConductorAsignado($request->user(), $pedido),
            403,
            'Solo el conductor asignado al viaje puede realizar esta acción.',
        );
    }

    private function esConductorAsignado(?User $user, Pedido $pedido): bool
    {
        if (! Roles::isConductor($user)) {
            return false;
        }

        $conductorId = Roles::conductorId($user);
        $pedido->loadMissing('viaje');

        return $conductorId !== null
            && $pedido->viaje !== null
            && (int) $pedido->viaje->conductor_id === $conductorId;
    }

    private function esClienteDueno(?User $user, Pedido $pedido): bool
    {
        if ($user === null) {
            return false;
        }

        if (Roles::isColector($user) || Roles::isConductor($user)) {
            return false;
        }

        return (int) $pedido->cliente_id === (int) $user->id;
    }

    private function puedeRegistrarPago(Pedido $pedido, $pagos, ?int $conductorId): bool
    {
        if ($conductorId === null || $pedido->estado === Pedido::STATUS_CANCELLED) {
            return false;
        }

        $pagado = $pagos
            ->filter(fn (Pago $pago): bool => ! in_array($pago->estado, [
                Pago::ESTADO_RECHAZADO,
                Pago::ESTADO_REEMBOLSADO,
            ], true))
            ->sum(fn (Pago $pago): float => (float) $pago->monto_usd);

        $saldo = round((float) $pedido->total_usd - $pagado, 2);

        return $saldo > 0.01;
    }

    /**
     * @return array<string, mixed>
     */
    private function payloadPedido(Pedido $pedido, $pagos, ?string $conductorNombre): array
    {
        $pagado = round((float) $pagos
            ->filter(fn (Pago $pago): bool => ! in_array($pago->estado, [
                Pago::ESTADO_RECHAZADO,
                Pago::ESTADO_REEMBOLSADO,
            ], true))
            ->sum(fn (Pago $pago): float => (float) $pago->monto_usd), 2);
        $saldo = round(max(0, (float) $pedido->total_usd - $pagado), 2);

        return [
            'id' => $pedido->id,
            'code' => $pedido->code,
            'estado' => $pedido->estado,
            'estado_pago' => $pedido->estado_pago,
            'total_usd' => number_format((float) $pedido->total_usd, 2, '.', ''),
            'total_ves' => $pedido->total_ves === null
                ? null
                : number_format((float) $pedido->total_ves, 2, '.', ''),
            'tasa_cambio' => $pedido->tasa_cambio === null ? null : (float) $pedido->tasa_cambio,
            'total_pagado_usd' => number_format($pagado, 2, '.', ''),
            'saldo_usd' => number_format($saldo, 2, '.', ''),
            'conductor_id' => $pedido->viaje?->conductor_id,
            'conductor_nombre' => $conductorNombre,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function payloadMetodo(MetodoPago $metodo): array
    {
        return [
            'value' => (string) $metodo->id,
            'id' => $metodo->id,
            'label' => $metodo->nombre,
            'tipo' => $metodo->tipo,
            'tipo_label' => MetodoPago::nombrePorTipo($metodo->tipo),
            'moneda' => $metodo->moneda,
            'referencia_requerida' => (bool) $metodo->referencia_requerida,
            'datos' => $metodo->datosDePago(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function payloadPago(Pago $pago): array
    {
        return [
            'id' => $pago->id,
            'metodo' => $pago->metodo,
            'metodo_label' => MetodoPago::nombrePorTipo($pago->metodo),
            'moneda' => $pago->moneda,
            'monto' => number_format((float) $pago->monto, 2, '.', ''),
            'monto_usd' => number_format((float) $pago->monto_usd, 2, '.', ''),
            'referencia' => $pago->referencia,
            'estado' => $pago->estado,
            'estado_label' => Pago::ESTADOS[$pago->estado] ?? $pago->estado,
            'motivo_rechazo' => $pago->motivo_rechazo,
            'created_at' => $pago->created_at?->toIso8601String(),
            'verificado_el' => $pago->verificado_el?->toIso8601String(),
        ];
    }
}
