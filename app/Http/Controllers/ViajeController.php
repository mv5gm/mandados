<?php

namespace App\Http\Controllers;

use App\Models\Conductor;
use App\Models\Pedido;
use App\Models\Viaje;
use App\Notifications\ViajeAsignado;
use App\Support\ArchivosFotos;
use App\Support\CartaAutorizacion;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class ViajeController extends Controller
{
    /**
     * Display a paginated listing of trips.
     */
    public function index(Request $request): Response
    {
        $search = $request->string('search')->trim()->toString();
        $estado = $request->string('estado')->trim()->toString();

        $viajes = Viaje::query()
            ->with([
                'conductor:id,usuario_id,placa,peso_maximo_kg',
                'conductor.user:id,name,foto_perfil',
                'pedidos:id,viaje_id,code,cliente_id,estado,rango_peso,total_usd,foto_recogida',
                'pedidos.cliente:id,name,foto_perfil',
            ])
            ->withCount('pedidos')
            ->withSum('pedidos', 'total_usd')
            ->when($search !== '', function (Builder $query) use ($search): void {
                $query->where(function (Builder $query) use ($search): void {
                    $query->where('code', 'like', "%{$search}%")
                        ->orWhereHas('conductor.user', fn (Builder $query) => $query
                            ->where('name', 'like', "%{$search}%"))
                        ->orWhereHas('conductor', fn (Builder $query) => $query
                            ->where('placa', 'like', "%{$search}%"));
                });
            })
            ->when($estado !== '', fn (Builder $query) => $query->where('estado', $estado))
            ->latest('id')
            ->paginate(10)
            ->withQueryString()
            ->through(fn (Viaje $viaje): array => [
                'id' => $viaje->id,
                'code' => $viaje->code,
                'conductor_id' => $viaje->conductor_id,
                'tipo_servicio' => $viaje->tipo_servicio,
                'estado' => $viaje->estado,
                'fecha_agendada' => $viaje->fecha_agendada?->toDateString(),
                'hora_corte' => $viaje->hora_corte?->format('Y-m-d\TH:i'),
                'asignado_el' => $viaje->asignado_el?->toIso8601String(),
                'completado_el' => $viaje->completado_el?->toIso8601String(),
                'pedidos_count' => $viaje->pedidos_count,
                'total_usd' => $viaje->pedidos_sum_total_usd,
                'conductor' => $viaje->conductor ? [
                    'id' => $viaje->conductor->id,
                    'placa' => $viaje->conductor->placa,
                    'peso_maximo_kg' => $viaje->conductor->peso_maximo_kg,
                    'name' => $viaje->conductor->user?->name,
                    'foto_perfil_url' => $viaje->conductor->user?->foto_perfil_url,
                ] : null,
                'pedidos' => $viaje->pedidos->map(fn (Pedido $pedido): array => [
                    'id' => $pedido->id,
                    'code' => $pedido->code,
                    'estado' => $pedido->estado,
                    'rango_peso' => $pedido->rango_peso,
                    'peso_kg' => $pedido->pesoEstimadoKg(),
                    'total_usd' => $pedido->total_usd,
                    'cliente' => $pedido->cliente?->name,
                    'cliente_foto_perfil_url' => $pedido->cliente?->foto_perfil_url,
                    'foto_recogida_url' => $pedido->foto_recogida
                        ? ArchivosFotos::url($pedido->foto_recogida)
                        : null,
                ])->values(),
            ]);

        $stats = [
            'total' => Viaje::query()->count(),
            'abiertos' => Viaje::query()->where('estado', Viaje::ESTADO_ABIERTO)->count(),
            'en_curso' => Viaje::query()
                ->whereIn('estado', [Viaje::ESTADO_ASIGNADO, Viaje::ESTADO_EN_PROGRESO])
                ->count(),
            'completados' => Viaje::query()->where('estado', Viaje::ESTADO_COMPLETADO)->count(),
        ];

        return Inertia::render('Viajes/Index', [
            'viajes' => $viajes,
            'stats' => $stats,
            'conductores' => Conductor::query()
                ->with('user:id,name,foto_perfil')
                ->orderBy('placa')
                ->get(['id', 'usuario_id', 'placa', 'peso_maximo_kg']),
            'pedidosDisponibles' => Pedido::query()
                ->with('cliente:id,name,foto_perfil')
                ->orderBy('code')
                ->get(['id', 'code', 'cliente_id', 'viaje_id', 'rango_peso', 'foto_recogida'])
                ->map(fn (Pedido $pedido): array => [
                    'id' => $pedido->id,
                    'code' => $pedido->code,
                    'cliente' => $pedido->cliente?->name,
                    'cliente_foto_perfil_url' => $pedido->cliente?->foto_perfil_url,
                    'foto_recogida_url' => $pedido->foto_recogida
                        ? ArchivosFotos::url($pedido->foto_recogida)
                        : null,
                    'viaje_id' => $pedido->viaje_id,
                    'rango_peso' => $pedido->rango_peso,
                    'peso_kg' => $pedido->pesoEstimadoKg(),
                ]),
            'filters' => [
                'search' => $search,
                'estado' => $estado,
            ],
        ]);
    }

    /**
     * Store a newly created trip.
     */
    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate($this->rules());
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

        return redirect()
            ->route('viajes.index')
            ->with('success', 'Viaje creado correctamente.');
    }

    /**
     * Update the given trip.
     */
    public function update(Request $request, Viaje $viaje): RedirectResponse
    {
        $validated = $request->validate($this->rules($viaje));
        $pedidoIds = $this->pedidoIds($request);

        $this->ensureVehicleCapacity($validated['conductor_id'], $pedidoIds);

        $conductorAnteriorId = $viaje->conductor_id;

        DB::transaction(function () use ($viaje, $validated, $pedidoIds): void {
            $viaje->fill($validated);

            if (filled($validated['code'] ?? null)) {
                $viaje->code = $validated['code'];
            }

            $this->stampStatus($viaje);
            $viaje->save();

            $this->syncPedidos($viaje, $pedidoIds);
        });

        if ((int) $validated['conductor_id'] !== (int) $conductorAnteriorId) {
            $this->notificarConductorAsignado($viaje);
            $this->notificarClientesPedidosAsignados($viaje);
        }

        return redirect()
            ->route('viajes.index')
            ->with('success', 'Viaje actualizado correctamente.');
    }

    /**
     * Delete the given trip. Its orders are kept and unassigned.
     */
    public function destroy(Viaje $viaje): RedirectResponse
    {
        DB::transaction(function () use ($viaje): void {
            $viaje->pedidos()->update(['viaje_id' => null]);
            $viaje->delete();
        });

        return redirect()
            ->route('viajes.index')
            ->with('success', 'Viaje movido a la papelera. Sus pedidos quedaron sin viaje.');
    }

    /**
     * Display a paginated listing of deleted trips.
     */
    public function trash(Request $request): Response
    {
        $search = $request->string('search')->trim()->toString();

        $viajes = Viaje::onlyTrashed()
            ->with([
                'conductor:id,usuario_id,placa',
                'conductor.user:id,name',
            ])
            ->withCount('pedidos')
            ->when($search !== '', function (Builder $query) use ($search): void {
                $query->where(function (Builder $query) use ($search): void {
                    $query->where('code', 'like', "%{$search}%")
                        ->orWhereHas('conductor.user', fn (Builder $query) => $query
                            ->where('name', 'like', "%{$search}%"))
                        ->orWhereHas('conductor', fn (Builder $query) => $query
                            ->where('placa', 'like', "%{$search}%"));
                });
            })
            ->latest('deleted_at')
            ->paginate(10)
            ->withQueryString()
            ->through(fn (Viaje $viaje): array => [
                'id' => $viaje->id,
                'code' => $viaje->code,
                'tipo_servicio' => $viaje->tipo_servicio,
                'estado' => $viaje->estado,
                'fecha_agendada' => $viaje->fecha_agendada?->toDateString(),
                'pedidos_count' => $viaje->pedidos_count,
                'deleted_at' => $viaje->deleted_at?->toIso8601String(),
                'conductor' => $viaje->conductor ? [
                    'name' => $viaje->conductor->user?->name,
                    'placa' => $viaje->conductor->placa,
                ] : null,
            ]);

        return Inertia::render('Viajes/Trash', [
            'viajes' => $viajes,
            'filters' => [
                'search' => $search,
            ],
        ]);
    }

    /**
     * Restore a soft-deleted trip.
     */
    public function restore(Viaje $viaje): RedirectResponse
    {
        $viaje->restore();

        return redirect()
            ->route('viajes.trash')
            ->with('success', 'Viaje restaurado correctamente.');
    }

    /**
     * Permanently delete the given trip.
     */
    public function forceDestroy(Viaje $viaje): RedirectResponse
    {
        DB::transaction(function () use ($viaje): void {
            $viaje->pedidos()->update(['viaje_id' => null]);
            $viaje->forceDelete();
        });

        return redirect()
            ->route('viajes.trash')
            ->with('success', 'Viaje eliminado permanentemente.');
    }

    /**
     * Unlink a single order from the given trip without deleting it.
     */
    public function desvincularPedido(Viaje $viaje, Pedido $pedido): RedirectResponse
    {
        $actualizados = $viaje->pedidos()
            ->whereKey($pedido->getKey())
            ->update(['viaje_id' => null]);

        if ($actualizados === 0) {
            abort(404, 'El pedido no pertenece a este viaje.');
        }

        return redirect()
            ->route('viajes.index')
            ->with('success', "Pedido {$pedido->code} desvinculado del viaje {$viaje->code}.");
    }

    /**
     * Unlink every order from the given trip without deleting them.
     */
    public function desvincularPedidos(Viaje $viaje): RedirectResponse
    {
        $total = $viaje->pedidos()->update(['viaje_id' => null]);

        return redirect()
            ->route('viajes.index')
            ->with(
                'success',
                $total > 0
                    ? "Se desvincularon {$total} pedido(s) del viaje {$viaje->code}."
                    : "El viaje {$viaje->code} no tiene pedidos vinculados.",
            );
    }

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
    /**
     * Download a single PDF containing the authorization letters of every
     * order assigned to the given trip.
     */
    public function cartaAutorizacion(Request $request, Viaje $viaje): HttpResponse
    {
        $pdf = CartaAutorizacion::generarViaje($viaje, $request);

        return $pdf->download("cartas-autorizacion-{$viaje->code}.pdf");
    }

    /**
     * Validation rules for creating and updating trips.
     *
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
     * Normalize the selected order ids.
     *
     * @return array<int, int>
     */
    private function pedidoIds(Request $request): array
    {
        $pedidos = $request->input('pedidos', []);

        return array_values(array_unique(array_map('intval', (array) $pedidos)));
    }

    /**
     * Ensure the selected orders do not exceed the driver's vehicle capacity.
     *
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
     * Assign the selected orders to the trip and release the previous ones.
     *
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

    /**
     * Generate a unique trip code when none is supplied.
     */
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

    /**
     * Set the timestamps that match the trip status when missing.
     */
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
}
