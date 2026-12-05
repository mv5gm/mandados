<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Conductor;
use App\Models\Pago;
use App\Models\Pedido;
use App\Models\Viaje;
use App\Support\Roles;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ViajeController extends Controller
{
    /**
     * Collectors see every trip; conductors only their assigned trips.
     */
    public function index(Request $request): JsonResponse
    {
        $query = Viaje::query();

        if (! Roles::isColector($request->user())) {
            $query->where('conductor_id', Roles::conductorId($request->user()) ?? -1);
        }

        $viajes = $query
            ->with([
                'conductor:id,usuario_id,placa,peso_maximo_kg',
                'conductor.user:id,name',
                'pedidos:id,viaje_id,code,cliente_id,estado,estado_pago,total_usd,entregado_el',
                'pedidos.cliente:id,name',
                'pedidos.pagos:id,pedido_id,monto_usd,estado',
            ])
            ->withCount('pedidos')
            ->withSum('pedidos', 'total_usd')
            ->latest('id')
            ->get()
            ->map(fn (Viaje $viaje): array => $this->payloadFor($request, $viaje));

        return response()->json(['viajes' => $viajes]);
    }

    /**
     * Catalog options used by the mobile form.
     */
    public function options(Request $request): JsonResponse
    {
        $options = [
            'estados' => [
                ['value' => Viaje::ESTADO_ABIERTO, 'label' => 'Abierto'],
                ['value' => Viaje::ESTADO_ASIGNADO, 'label' => 'Asignado'],
                ['value' => Viaje::ESTADO_EN_PROGRESO, 'label' => 'En progreso'],
                ['value' => Viaje::ESTADO_COMPLETADO, 'label' => 'Completado'],
                ['value' => Viaje::ESTADO_CANCELADO, 'label' => 'Cancelado'],
            ],
            'tipos_servicio' => [
                ['value' => 'estandar', 'label' => 'Estándar'],
                ['value' => Pedido::SERVICE_TYPE_EXPRESS, 'label' => 'Express'],
            ],
        ];

        $isColector = Roles::isColector($request->user());
        $conductorId = Roles::conductorId($request->user());

        $conductores = Conductor::query()
            ->where('estatus', Conductor::ESTATUS_APROBADO)
            ->with('user:id,name');

        if (! $isColector) {
            $conductores->whereKey($conductorId ?? -1);
        }

        $options['conductores'] = $conductores
            ->orderBy('placa')
            ->get(['id', 'usuario_id', 'placa', 'peso_maximo_kg'])
            ->map(fn (Conductor $conductor): array => [
                'value' => (string) $conductor->id,
                'label' => sprintf(
                    '%s · %s (%s kg)',
                    $conductor->user?->name ?? 'Conductor',
                    $conductor->placa,
                    $conductor->peso_maximo_kg,
                ),
            ]);

        $pedidos = Pedido::query()->with('cliente:id,name');

        if (! $isColector) {
            $pedidos->whereIn('viaje_id', Roles::assignedViajeIds($request->user()) ?: [-1]);
        }

        $options['pedidos'] = $pedidos
            ->orderBy('code')
            ->get(['id', 'code', 'cliente_id', 'viaje_id', 'rango_peso'])
            ->map(fn (Pedido $pedido): array => [
                'value' => (string) $pedido->id,
                'label' => sprintf('%s · %s', $pedido->code, $pedido->cliente?->name ?? 'Sin cliente'),
                'viaje_id' => $pedido->viaje_id,
            ]);

        return response()->json($options);
    }

    /**
     * Create a trip and assign the selected orders to it.
     */
    public function store(Request $request): JsonResponse
    {
        $this->ensureCanMutate($request);
        $this->normalize($request);
        $validated = $request->validate($this->rules(), $this->messages());
        $pedidoIds = $this->pedidoIds($request);

        $this->ensureVehicleCapacity($validated['conductor_id'], $pedidoIds);

        $viaje = DB::transaction(function () use ($validated, $pedidoIds): Viaje {
            $viaje = new Viaje($validated);
            $viaje->code = $this->resolveCode($validated['code'] ?? null);
            $this->stampStatus($viaje);
            $viaje->save();

            $this->syncPedidos($viaje, $pedidoIds);

            return $viaje;
        });

        return response()->json([
            'message' => 'Viaje creado correctamente.',
            'viaje' => $this->payloadFor($request, $viaje),
        ], 201);
    }

    /**
     * Show one trip.
     */
    public function show(Request $request, Viaje $viaje): JsonResponse
    {
        $this->ensureAssigned($request, $viaje);

        return response()->json(['viaje' => $this->payloadFor($request, $viaje)]);
    }

    /**
     * Update a trip and its assigned orders.
     */
    public function update(Request $request, Viaje $viaje): JsonResponse
    {
        $this->ensureCanMutate($request);
        $this->normalize($request);
        $validated = $request->validate($this->rules($viaje), $this->messages());
        $pedidoIds = $this->pedidoIds($request);

        $this->ensureVehicleCapacity($validated['conductor_id'], $pedidoIds);

        $viaje = DB::transaction(function () use ($viaje, $validated, $pedidoIds): Viaje {
            $viaje->fill($validated);

            if (filled($validated['code'] ?? null)) {
                $viaje->code = $validated['code'];
            }

            $this->stampStatus($viaje);
            $viaje->save();
            $this->syncPedidos($viaje, $pedidoIds);

            return $viaje;
        });

        return response()->json([
            'message' => 'Viaje actualizado correctamente.',
            'viaje' => $this->payloadFor($request, $viaje),
        ]);
    }

    /**
     * Delete a trip. Its orders are kept but unassigned.
     */
    public function destroy(Request $request, Viaje $viaje): JsonResponse
    {
        $this->ensureCanMutate($request);

        DB::transaction(function () use ($viaje): void {
            Pedido::query()->where('viaje_id', $viaje->id)->update(['viaje_id' => null]);
            $viaje->delete();
        });

        return response()->json(['message' => 'Viaje eliminado correctamente.']);
    }

    /**
     * Conductors have read-only access to their assigned trips.
     */
    private function ensureCanMutate(Request $request): void
    {
        abort_unless(
            Roles::isColector($request->user()),
            403,
            'Tu rol solo puede consultar los viajes asignados.',
        );
    }

    /**
     * Conductors can only open trips assigned to their conductor profile.
     */
    private function ensureAssigned(Request $request, Viaje $viaje): void
    {
        if (Roles::isColector($request->user())) {
            return;
        }

        $conductorId = Roles::conductorId($request->user());

        abort_unless(
            $conductorId !== null && (int) $viaje->conductor_id === $conductorId,
            403,
            'Este viaje no está asignado a tu conductor.',
        );
    }

    /**
     * Accept unaccented aliases from mobile clients.
     */
    private function normalize(Request $request): void
    {
        $value = $request->input('tipo_servicio');

        if ($value === 'estandar') {
            $request->merge(['tipo_servicio' => Pedido::SERVICE_TYPE_STANDARD]);
        }
    }

    /**
     * @return array<string, string>
     */
    private function messages(): array
    {
        return [
            'required' => 'Este campo es obligatorio.',
            'conductor_id.required' => 'Selecciona un conductor.',
            'conductor_id.exists' => 'El conductor seleccionado no existe.',
            'fecha_agendada.required' => 'La fecha del viaje es obligatoria.',
            'in' => 'Selecciona una opción válida.',
            'date' => 'Ingresa una fecha y hora válidas.',
            'exists' => 'Uno de los pedidos seleccionados no existe.',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function rules(?Viaje $viaje = null): array
    {
        return [
            'code' => [
                'nullable',
                'string',
                'max:20',
                Rule::unique('viajes', 'code')->ignore($viaje?->id),
            ],
            'conductor_id' => ['required', 'integer', 'exists:conductores,id'],
            'tipo_servicio' => ['required', Rule::in([
                Pedido::SERVICE_TYPE_STANDARD,
                Pedido::SERVICE_TYPE_EXPRESS,
            ])],
            'estado' => ['required', Rule::in([
                Viaje::ESTADO_ABIERTO,
                Viaje::ESTADO_ASIGNADO,
                Viaje::ESTADO_EN_PROGRESO,
                Viaje::ESTADO_COMPLETADO,
                Viaje::ESTADO_CANCELADO,
            ])],
            'fecha_agendada' => ['required', 'date'],
            'hora_corte' => ['nullable', 'date'],
            'pedidos' => ['sometimes', 'array'],
            'pedidos.*' => ['integer', 'exists:pedidos,id'],
        ];
    }

    /**
     * @return array<int, int>
     */
    private function pedidoIds(Request $request): array
    {
        $pedidos = $request->input('pedidos', []);

        return array_values(array_unique(array_map('intval', (array) $pedidos)));
    }

    /**
     * @param  array<int, int>  $pedidoIds
     */
    private function ensureVehicleCapacity(mixed $conductorId, array $pedidoIds): void
    {
        if ($pedidoIds === []) {
            return;
        }

        $conductor = Conductor::query()->findOrFail($conductorId);
        $pesoTotal = Pedido::query()
            ->whereIn('id', $pedidoIds)
            ->get(['rango_peso'])
            ->sum(fn (Pedido $pedido): int => $pedido->pesoEstimadoKg());
        $capacidad = (int) $conductor->peso_maximo_kg;

        if ($pesoTotal > $capacidad) {
            throw ValidationException::withMessages([
                'pedidos' => sprintf(
                    'El peso total de los pedidos seleccionados es de %d kg y supera la capacidad máxima del vehículo del conductor (%d kg).',
                    $pesoTotal,
                    $capacidad,
                ),
            ]);
        }
    }

    /**
     * @param  array<int, int>  $pedidoIds
     */
    private function syncPedidos(Viaje $viaje, array $pedidoIds): void
    {
        Pedido::query()
            ->where('viaje_id', $viaje->id)
            ->update(['viaje_id' => null]);

        if ($pedidoIds !== []) {
            Pedido::query()
                ->whereIn('id', $pedidoIds)
                ->update(['viaje_id' => $viaje->id]);
        }
    }

    private function resolveCode(?string $code): string
    {
        if (filled($code)) {
            return $code;
        }

        $lastCode = Viaje::query()
            ->where('code', 'like', 'VJE-%')
            ->orderByDesc('id')
            ->value('code');

        $sequence = $lastCode ? (int) substr($lastCode, 4) + 1 : 1;

        do {
            $candidate = 'VJE-'.str_pad((string) $sequence, 6, '0', STR_PAD_LEFT);
            $sequence++;
        } while (Viaje::query()->where('code', $candidate)->exists());

        return $candidate;
    }

    private function stampStatus(Viaje $viaje): void
    {
        if (in_array($viaje->estado, [
            Viaje::ESTADO_ASIGNADO,
            Viaje::ESTADO_EN_PROGRESO,
            Viaje::ESTADO_COMPLETADO,
        ], true) && $viaje->asignado_el === null) {
            $viaje->asignado_el = now();
        }

        if ($viaje->estado === Viaje::ESTADO_COMPLETADO && $viaje->completado_el === null) {
            $viaje->completado_el = now();
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function payloadFor(Request $request, Viaje $viaje): array
    {
        $conductorId = Roles::isConductor($request->user())
            ? Roles::conductorId($request->user())
            : null;

        return $this->payload($viaje, $conductorId);
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(Viaje $viaje, ?int $conductorId = null): array
    {
        $viaje->loadMissing([
            'conductor:id,usuario_id,placa,peso_maximo_kg',
            'conductor.user:id,name',
            'pedidos:id,viaje_id,code,cliente_id,estado,estado_pago,total_usd,entregado_el',
            'pedidos.cliente:id,name',
            'pedidos.pagos:id,pedido_id,monto_usd,estado',
        ]);

        $puedeRegistrarEntrega = $conductorId !== null
            && $conductorId === (int) $viaje->conductor_id
            && $viaje->estado === Viaje::ESTADO_ABIERTO;

        return [
            'id' => $viaje->id,
            'code' => $viaje->code,
            'conductor_id' => $viaje->conductor_id,
            'conductor_nombre' => $viaje->conductor?->user?->name,
            'conductor_placa' => $viaje->conductor?->placa,
            'capacidad_kg' => $viaje->conductor?->peso_maximo_kg,
            'tipo_servicio' => $viaje->tipo_servicio === Pedido::SERVICE_TYPE_STANDARD
                ? 'estandar'
                : $viaje->tipo_servicio,
            'estado' => $viaje->estado,
            'fecha_agendada' => $viaje->fecha_agendada?->toDateString(),
            'hora_corte' => $viaje->hora_corte?->format('Y-m-d\TH:i'),
            'asignado_el' => $viaje->asignado_el?->toIso8601String(),
            'completado_el' => $viaje->completado_el?->toIso8601String(),
            'puede_registrar_entrega' => $puedeRegistrarEntrega,
            'pedidos_count' => $viaje->pedidos_count,
            'total_usd' => $viaje->pedidos_sum_total_usd,
            'pedidos' => $viaje->pedidos->map(function (Pedido $pedido) use ($puedeRegistrarEntrega): array {
                $pagos = $pedido->pagos->filter(
                    fn (Pago $pago): bool => ! in_array($pago->estado, [
                        Pago::ESTADO_RECHAZADO,
                        Pago::ESTADO_REEMBOLSADO,
                    ], true),
                );
                $pagado = round($pagos->sum(fn (Pago $pago): float => (float) $pago->monto_usd), 2);
                $saldo = round(max(0, (float) $pedido->total_usd - $pagado), 2);

                return [
                    'id' => $pedido->id,
                    'code' => $pedido->code,
                    'estado' => $pedido->estado,
                    'estado_pago' => $pedido->estado_pago,
                    'entregado_el' => $pedido->entregado_el?->toIso8601String(),
                    'cliente_nombre' => $pedido->cliente?->name,
                    'total_usd' => $pedido->total_usd,
                    'pagos_count' => $pagos->count(),
                    'total_pagado_usd' => number_format($pagado, 2, '.', ''),
                    'saldo_usd' => number_format($saldo, 2, '.', ''),
                    'puede_entregar' => $puedeRegistrarEntrega
                        && $pedido->estado !== Pedido::STATUS_CANCELLED
                        && ($pedido->estado !== Pedido::STATUS_DELIVERED || $saldo > 0.01),
                ];
            })->values()->all(),
            'created_at' => $viaje->created_at?->toIso8601String(),
            'updated_at' => $viaje->updated_at?->toIso8601String(),
        ];
    }
}
