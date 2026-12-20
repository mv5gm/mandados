<?php

namespace App\Http\Controllers\Api;

use App\Actions\RegistrarEntregaPedido;
use App\Http\Controllers\Controller;
use App\Models\MetodoPago;
use App\Models\Pedido;
use App\Models\TasaCambio;
use App\Models\Viaje;
use App\Support\Roles;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class EntregaController extends Controller
{
    public function __construct(private readonly RegistrarEntregaPedido $registrar) {}

    /**
     * Métodos de pago activos del conductor asignado y tasa vigente.
     */
    public function options(Request $request, Viaje $viaje): JsonResponse
    {
        $this->ensureAssignedConductor($request, $viaje);

        $metodos = MetodoPago::query()
            ->with('tipoMetodoPago')
            ->where('es_empresa', false)
            ->where('conductor_id', $viaje->conductor_id)
            ->activo()
            ->orderByDesc('predeterminado')
            ->orderBy('nombre')
            ->get()
            ->map(fn (MetodoPago $metodo): array => [
                'value' => (string) $metodo->id,
                'id' => $metodo->id,
                'label' => $metodo->nombre,
                'tipo' => $metodo->tipo,
                'moneda' => $metodo->moneda,
                'referencia_requerida' => (bool) $metodo->referencia_requerida,
                'datos' => $metodo->datosDePago(),
            ])
            ->values()
            ->all();

        return response()->json([
            'metodos' => $metodos,
            'tasa_cambio' => TasaCambio::actual('USD')?->tasa,
        ]);
    }

    /**
     * Marca un pedido como entregado. El pago se registra por separado con el
     * endpoint de pagos del pedido.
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

        $resultado = $this->registrar->handle($viaje, $pedido, $request->user());

        return response()->json([
            'message' => 'Entrega registrada correctamente.',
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
        if (! in_array($viaje->estado, [Viaje::ESTADO_ABIERTO, Viaje::ESTADO_EN_PROGRESO], true)) {
            throw ValidationException::withMessages([
                'viaje' => 'El viaje debe estar abierto o en progreso para registrar entregas.',
            ]);
        }
    }
}
