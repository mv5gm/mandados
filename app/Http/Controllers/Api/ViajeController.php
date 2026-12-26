<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Conductor;
use App\Models\HistorialEstadoPedido;
use App\Models\MetodoPago;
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
                'pedidos.cliente:id,name,foto_perfil',
                'pedidos.pagos:id,pedido_id,metodo,moneda,monto,monto_usd,referencia,estado,motivo_rechazo,created_at,verificado_el',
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
        } else {
            // Para crear/gestionar viajes, mostrar solo pedidos sin viaje asignado.
            // (Los ya asignados a este viaje se conservan en el formulario de edición.)
            $pedidos->where(function ($query) use ($request): void {
                $query->whereNull('viaje_id')
                    ->whereNotIn('estado', [Pedido::STATUS_DELIVERED, Pedido::STATUS_CANCELLED]);

                $viajeId = $request->integer('viaje_id');
                if ($viajeId > 0) {
                    $query->orWhere('viaje_id', $viajeId);
                }
            });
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

        $this->notificarConductorAsignado($viaje);
        $this->notificarClientesPedidosAsignados($viaje);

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

        $conductorAnteriorId = $viaje->conductor_id;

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

        if ((int) $validated['conductor_id'] !== (int) $conductorAnteriorId) {
            $this->notificarConductorAsignado($viaje);
            $this->notificarClientesPedidosAsignados($viaje);
        }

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
     * Cambia el estado del viaje (completar/cancelar) con reglas por rol.
     */
    public function updateEstado(Request $request, Viaje $viaje): JsonResponse
    {
        $validated = $request->validate([
            'estado' => ['required', Rule::in([Viaje::ESTADO_COMPLETADO, Viaje::ESTADO_CANCELADO])],
        ], [
            'estado.required' => 'Selecciona el estado del viaje.',
            'estado.in' => 'El estado seleccionado no es válido.',
        ]);

        $estado = $validated['estado'];
        $user = $request->user();

        if ($estado === Viaje::ESTADO_CANCELADO) {
            if (! Roles::isColector($user)) {
                $conductorId = Roles::conductorId($user);
                abort_unless(
                    Roles::isConductor($user)
                        && $conductorId !== null
                        && (int) $viaje->conductor_id === $conductorId,
                    403,
                    'Solo el conductor asignado o un colector puede cancelar este viaje.',
                );
            }

            if ($viaje->estado === Viaje::ESTADO_CANCELADO) {
                throw ValidationException::withMessages([
                    'estado' => 'El viaje ya está cancelado.',
                ]);
            }

            $tieneEntregados = $viaje->pedidos()
                ->where('estado', Pedido::STATUS_DELIVERED)
                ->exists();

            if ($tieneEntregados) {
                throw ValidationException::withMessages([
                    'estado' => 'No se puede cancelar un viaje que tiene pedidos entregados.',
                ]);
            }
        }

        if ($estado === Viaje::ESTADO_COMPLETADO) {
            abort_unless(
                Roles::isColector($user),
                403,
                'Solo un colector puede marcar el viaje como completado.',
            );

            if ($viaje->estado === Viaje::ESTADO_COMPLETADO) {
                throw ValidationException::withMessages([
                    'estado' => 'El viaje ya está completado.',
                ]);
            }

            $total = $viaje->pedidos()->count();
            $entregados = $viaje->pedidos()
                ->where('estado', Pedido::STATUS_DELIVERED)
                ->count();

            if ($total === 0 || $entregados !== $total) {
                throw ValidationException::withMessages([
                    'estado' => 'No se puede completar el viaje hasta que todos sus pedidos estén entregados.',
                ]);
            }
        }

        $viaje->estado = $estado;
        $this->stampStatus($viaje);
        $viaje->save();

        $message = $estado === Viaje::ESTADO_COMPLETADO
            ? 'Viaje marcado como completado.'
            : 'Viaje cancelado correctamente.';

        return response()->json([
            'message' => $message,
            'viaje' => $this->payloadFor($request, $viaje),
        ]);
    }

    /**
     * Pedidos disponibles para agregar al viaje (todos los creados, con contexto).
     */
    public function availablePedidos(Request $request, Viaje $viaje): JsonResponse
    {
        $this->ensureAssigned($request, $viaje);

        $pedidos = Pedido::query()
            ->with(['cliente:id,name,email,foto_perfil', 'viaje:id,code', 'documentos:id,pedido_id,tipo,path'])
            ->latest('id')
            ->get()
            ->map(function (Pedido $pedido) use ($viaje): array {
                $fotoPedido = $pedido->documentos->firstWhere('tipo', 'foto_pedido');
                $fotoPedidoUrl = $fotoPedido?->urlPublica();

                $fotoClienteUrl = $pedido->cliente?->foto_perfil_url;

                return [
                    'id' => $pedido->id,
                    'code' => $pedido->code,
                    'cliente_nombre' => $pedido->cliente?->name,
                    'cliente_email' => $pedido->cliente?->email,
                    'cliente_foto_url' => $fotoClienteUrl,
                    'foto_pedido_url' => $fotoPedidoUrl,
                    'viaje_id' => $pedido->viaje_id,
                    'viaje_code' => $pedido->viaje?->code,
                    'estado' => $pedido->estado,
                    'estado_pago' => $pedido->estado_pago,
                    'tracking_mrw' => $pedido->tracking_mrw,
                    'remitente' => $pedido->remitente,
                    'descripcion' => $pedido->descripcion,
                    'tipo_servicio' => $pedido->tipo_servicio === Pedido::SERVICE_TYPE_STANDARD
                        ? 'estandar'
                        : $pedido->tipo_servicio,
                    'rango_peso' => $pedido->rango_peso,
                    'tipo_paquete' => $pedido->tipo_paquete,
                    'sector_entrega' => $pedido->sector_entrega,
                    'calle_entrega' => $pedido->calle_entrega,
                    'referencia_entrega' => $pedido->referencia_entrega,
                    'total_usd' => $pedido->total_usd,
                    'en_este_viaje' => (int) $pedido->viaje_id === $viaje->id,
                    'disponible' => $pedido->viaje_id === null
                        && $pedido->estado !== Pedido::STATUS_CANCELLED
                        && $pedido->estado !== Pedido::STATUS_DELIVERED,
                ];
            });

        return response()->json(['pedidos' => $pedidos]);
    }

    /**
     * Agrega pedidos existentes al viaje y los marca como recogidos.
     */
    public function addPedidos(Request $request, Viaje $viaje): JsonResponse
    {
        $this->ensureCanAddPedidos($request, $viaje);

        $validated = $request->validate([
            'pedidos' => ['required', 'array', 'min:1'],
            'pedidos.*' => ['integer', 'distinct', 'exists:pedidos,id'],
        ], [
            'pedidos.required' => 'Selecciona al menos un pedido.',
            'pedidos.min' => 'Selecciona al menos un pedido.',
            'pedidos.*.exists' => 'Uno de los pedidos seleccionados no existe.',
            'pedidos.*.distinct' => 'No repitas pedidos.',
        ]);

        $pedidoIds = array_values(array_unique(array_map('intval', $validated['pedidos'])));

        $this->ensureVehicleCapacityForAdd($viaje, $pedidoIds);

        DB::transaction(function () use ($viaje, $pedidoIds, $request): void {
            $pedidos = Pedido::query()
                ->whereIn('id', $pedidoIds)
                ->lockForUpdate()
                ->get();

            if ($pedidos->count() !== count($pedidoIds)) {
                throw ValidationException::withMessages([
                    'pedidos' => 'Uno de los pedidos seleccionados no existe.',
                ]);
            }

            foreach ($pedidos as $pedido) {
                if ((int) $pedido->viaje_id === $viaje->id) {
                    continue;
                }

                if ($pedido->viaje_id !== null) {
                    throw ValidationException::withMessages([
                        'pedidos' => "El pedido {$pedido->code} ya está asignado a otro viaje.",
                    ]);
                }

                if ($pedido->estado === Pedido::STATUS_CANCELLED) {
                    throw ValidationException::withMessages([
                        'pedidos' => "El pedido {$pedido->code} está cancelado y no se puede agregar.",
                    ]);
                }

                if ($pedido->estado === Pedido::STATUS_DELIVERED) {
                    throw ValidationException::withMessages([
                        'pedidos' => "El pedido {$pedido->code} ya fue entregado.",
                    ]);
                }

                $pedido->viaje_id = $viaje->id;
                $pedido->estado = Pedido::STATUS_PICKED_UP;
                $pedido->recogido_el = $pedido->recogido_el ?? now();
                $pedido->save();

                HistorialEstadoPedido::query()->create([
                    'pedido_id' => $pedido->id,
                    'estado' => Pedido::STATUS_PICKED_UP,
                    'notes' => "Pedido agregado al viaje {$viaje->code} por el conductor.",
                    'cambiado_por' => $request->user()->id,
                ]);
            }
        });

        $viaje->refresh();

        return response()->json([
            'message' => 'Pedidos agregados al viaje correctamente.',
            'viaje' => $this->payloadFor($request, $viaje),
        ]);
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
     * Colector puede agregar pedidos a cualquier viaje; conductor solo al suyo y si está abierto.
     */
    private function ensureCanAddPedidos(Request $request, Viaje $viaje): void
    {
        if (Roles::isColector($request->user())) {
            return;
        }

        $conductorId = Roles::conductorId($request->user());

        abort_unless(
            Roles::isConductor($request->user())
                && $conductorId !== null
                && (int) $viaje->conductor_id === $conductorId,
            403,
            'Solo el conductor asignado puede agregar pedidos a este viaje.',
        );

        if (! in_array($viaje->estado, [Viaje::ESTADO_ABIERTO, Viaje::ESTADO_EN_PROGRESO], true)) {
            throw ValidationException::withMessages([
                'viaje' => 'El viaje debe estar abierto o en progreso para agregar pedidos.',
            ]);
        }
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
     * Valida capacidad al agregar pedidos a un viaje existente (incluye los ya asignados).
     *
     * @param  array<int, int>  $pedidoIds
     */
    private function ensureVehicleCapacityForAdd(Viaje $viaje, array $pedidoIds): void
    {
        $nuevos = array_values(array_diff($pedidoIds, $viaje->pedidos()->pluck('id')->map(fn ($id) => (int) $id)->all()));
        if ($nuevos === []) {
            return;
        }

        $conductor = $viaje->conductor ?? Conductor::query()->findOrFail($viaje->conductor_id);
        $pesoActual = (int) $viaje->pedidos()->get(['rango_peso'])->sum(fn (Pedido $pedido): int => $pedido->pesoEstimadoKg());
        $pesoNuevo = (int) Pedido::query()->whereIn('id', $nuevos)->get(['rango_peso'])->sum(fn (Pedido $pedido): int => $pedido->pesoEstimadoKg());
        $capacidad = (int) $conductor->peso_maximo_kg;
        $total = $pesoActual + $pesoNuevo;

        if ($total > $capacidad) {
            throw ValidationException::withMessages([
                'pedidos' => sprintf(
                    'El peso total del viaje sería de %d kg y supera la capacidad máxima del vehículo (%d kg).',
                    $total,
                    $capacidad,
                ),
            ]);
        }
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

        // Incluir viajes eliminados lógicamente: el índice único de `code`
        // también los considera, así que no se puede reutilizar su código.
        $sequence = 1;

        $codes = Viaje::withTrashed()
            ->where('code', 'like', 'VJE-%')
            ->pluck('code');

        foreach ($codes as $code) {
            $number = (int) substr((string) $code, 4);
            if ($number >= $sequence) {
                $sequence = $number + 1;
            }
        }

        do {
            $candidate = 'VJE-'.str_pad((string) $sequence, 6, '0', STR_PAD_LEFT);
            $sequence++;
        } while (Viaje::withTrashed()->where('code', $candidate)->exists());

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
    /**
     * Notify the assigned driver about the trip.
     */
    private function notificarConductorAsignado(Viaje $viaje): void
    {
        $viaje->loadMissing('conductor.user');

        $user = $viaje->conductor?->user;
        if (! $user) {
            return;
        }

        $user->notify(new ViajeAsignado($viaje));

        $fecha = $viaje->fecha_agendada?->format('d/m/Y');
        app(\App\Services\ExpoPushService::class)->send(
            $user->tokensDispositivo()->get(['id', 'token', 'plataforma']),
            'Nuevo viaje asignado',
            $fecha
                ? "Se te asignó el viaje {$viaje->code} para el {$fecha}."
                : "Se te asignó el viaje {$viaje->code}.",
            [
                'type' => 'viaje_asignado',
                'viaje_id' => $viaje->id,
                'viaje_code' => $viaje->code,
                'action' => [
                    'route' => '/viajes/[id]',
                    'params' => ['id' => (string) $viaje->id],
                ],
            ],
        );
    }


    /**
     * Notify clients whose orders were attached to the trip.
     */
    private function notificarClientesPedidosAsignados(Viaje $viaje): void
    {
        $viaje->loadMissing(['pedidos.cliente.tokensDispositivo']);

        foreach ($viaje->pedidos as $pedido) {
            $cliente = $pedido->cliente;
            if (! $cliente) {
                continue;
            }

            $cliente->notify(new \App\Notifications\PedidoAsignadoAConductor($pedido, $viaje));

            app(\App\Services\ExpoPushService::class)->send(
                $cliente->tokensDispositivo,
                'Pedido asignado',
                'Su pedido fue asignado a un conductor.',
                [
                    'type' => 'pedido_asignado_conductor',
                    'pedido_id' => $pedido->id,
                    'pedido_code' => $pedido->code,
                    'viaje_id' => $viaje->id,
                    'action' => [
                        'route' => '/pedidos/[id]',
                        'params' => ['id' => (string) $pedido->id],
                    ],
                ],
            );
        }
    }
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
            'pedidos:id,viaje_id,code,cliente_id,estado,estado_pago,total_usd,entregado_el,sector_entrega,calle_entrega,referencia_entrega,lat_entrega,lon_entrega',
            'pedidos.cliente:id,name,foto_perfil',
            'pedidos.pagos:id,pedido_id,metodo,moneda,monto,monto_usd,referencia,estado,motivo_rechazo,created_at,verificado_el',
        ]);

        $puedeRegistrarEntrega = $conductorId !== null
            && $conductorId === (int) $viaje->conductor_id
            && in_array($viaje->estado, [Viaje::ESTADO_ABIERTO, Viaje::ESTADO_EN_PROGRESO], true);

        $pedidos = $viaje->pedidos;
        $totalUsd = $viaje->pedidos_sum_total_usd;

        if ($totalUsd === null) {
            $totalUsd = round((float) $pedidos->sum(fn (Pedido $pedido): float => (float) $pedido->total_usd), 2);
        }

        $todosListos = $pedidos->isNotEmpty() && $pedidos->every(function (Pedido $pedido): bool {
            $pagos = $pedido->pagos->filter(
                fn (Pago $pago): bool => ! in_array($pago->estado, [
                    Pago::ESTADO_RECHAZADO,
                    Pago::ESTADO_REEMBOLSADO,
                ], true),
            );
            $pagado = round($pagos->sum(fn (Pago $pago): float => (float) $pago->monto_usd), 2);
            $saldo = round(max(0, (float) $pedido->total_usd - $pagado), 2);

            return $pedido->estado === Pedido::STATUS_DELIVERED
                && $saldo <= 0.01
                && $pedido->estado_pago === Pedido::PAYMENT_VERIFIED;
        });

        $conductorUser = $viaje->conductor?->user;

        return [
            'id' => $viaje->id,
            'code' => $viaje->code,
            'conductor_id' => $viaje->conductor_id,
            'conductor_nombre' => $conductorUser?->name,
            'conductor_foto_url' => $conductorUser?->foto_perfil_url,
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
            'puede_completar' => $todosListos
                && ! in_array($viaje->estado, [Viaje::ESTADO_COMPLETADO, Viaje::ESTADO_CANCELADO], true),
            'pedidos_count' => $viaje->pedidos_count ?? $pedidos->count(),
            'total_usd' => $totalUsd,
            'pedidos' => $pedidos->map(function (Pedido $pedido) use ($puedeRegistrarEntrega): array {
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
                    'cliente_foto_url' => $pedido->cliente?->foto_perfil_url,
                    'sector_entrega' => $pedido->sector_entrega,
                    'calle_entrega' => $pedido->calle_entrega,
                    'referencia_entrega' => $pedido->referencia_entrega,
                    'lat_entrega' => $pedido->lat_entrega,
                    'lon_entrega' => $pedido->lon_entrega,
                    'total_usd' => $pedido->total_usd,
                    'pagos_count' => $pagos->count(),
                    'total_pagado_usd' => number_format($pagado, 2, '.', ''),
                    'saldo_usd' => number_format($saldo, 2, '.', ''),
                    'pagos' => $pagos
                        ->sortByDesc('id')
                        ->values()
                        ->map(fn (Pago $pago): array => [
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
                        ])
                        ->all(),
                    'puede_entregar' => $puedeRegistrarEntrega
                        && $pedido->estado !== Pedido::STATUS_CANCELLED
                        && ! (
                            $pedido->estado === Pedido::STATUS_DELIVERED
                            && $saldo <= 0.01
                            && $pedido->estado_pago === Pedido::PAYMENT_VERIFIED
                        ),
                ];
            })->values()->all(),
            'created_at' => $viaje->created_at?->toIso8601String(),
            'updated_at' => $viaje->updated_at?->toIso8601String(),
        ];
    }
}
