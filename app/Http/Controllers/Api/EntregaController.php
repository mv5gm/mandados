<?php

namespace App\Http\Controllers\Api;

use App\Actions\RegistrarEntregaPedido;
use App\Http\Controllers\Controller;
use App\Models\Pedido;
use App\Models\TasaCambio;
use App\Models\Viaje;
use App\Support\MetodosPagoEmpresa;
use App\Support\Roles;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class EntregaController extends Controller
{
    public function __construct(private readonly RegistrarEntregaPedido $registrar) {}

    /**
     * Métodos de pago de la empresa y tasa vigente para el viaje del conductor.
     */
    public function options(Request $request, Viaje $viaje): JsonResponse
    {
        $this->ensureAssignedConductor($request, $viaje);

        return response()->json([
            'metodos' => MetodosPagoEmpresa::opciones(),
            'tasa_cambio' => TasaCambio::actual('USD')?->tasa,
        ]);
    }

    /**
     * Marca un pedido como entregado y registra uno o varios pagos.
     */
    public function store(Request $request, Viaje $viaje, Pedido $pedido): JsonResponse
    {
        $this->ensureAssignedConductor($request, $viaje);
        $this->ensureOpenViaje($viaje);

        abort_unless(
            (int) $pedido->viaje_id === $viaje->id,
            404,
            'El pedido no pertenece a este viaje.',
        );

        $validated = $request->validate([
            'marcar_entregado' => ['required', 'boolean'],
            'pagos' => ['present', 'array', 'max:10'],
            'pagos.*.metodo' => ['required', 'string', Rule::in(array_keys(MetodosPagoEmpresa::all()))],
            'pagos.*.monto' => ['required', 'numeric', 'min:0.01', 'max:1000000000'],
            'pagos.*.referencia' => ['nullable', 'string', 'max:60'],
            'pagos.*.banco' => ['nullable', 'string', 'max:60'],
            'pagos.*.telefono_pagante' => ['nullable', 'string', 'max:30'],
        ], [
            'required' => 'Este campo es obligatorio.',
            'boolean' => 'Indica si el pedido fue entregado.',
            'present' => 'Debes enviar la lista de pagos.',
            'array' => 'La lista de pagos no es válida.',
            'max' => 'El valor excede el máximo permitido.',
            'in' => 'Selecciona un método de pago de la empresa.',
            'numeric' => 'Ingresa un monto válido.',
            'min' => 'El monto debe ser mayor que cero.',
            'string' => 'El valor no es válido.',
        ]);

        $resultado = $this->registrar->handle(
            $viaje,
            $pedido,
            $request->user(),
            $validated['pagos'],
            (bool) $validated['marcar_entregado'],
        );

        return response()->json([
            'message' => 'Entrega y pagos registrados correctamente.',
            ...$resultado,
        ]);
    }

    /**
     * Solo el conductor asignado puede registrar entregas de este viaje.
     */
    private function ensureAssignedConductor(Request $request, Viaje $viaje): void
    {
        $conductorId = Roles::conductorId($request->user());

        abort_unless(
            Roles::isConductor($request->user())
                && $conductorId !== null
                && $conductorId === (int) $viaje->conductor_id,
            403,
            'Solo el conductor asignado puede registrar la entrega de este viaje.',
        );
    }

    private function ensureOpenViaje(Viaje $viaje): void
    {
        if ($viaje->estado !== Viaje::ESTADO_ABIERTO) {
            throw ValidationException::withMessages([
                'viaje' => 'El viaje debe estar abierto para registrar entregas.',
            ]);
        }
    }
}
