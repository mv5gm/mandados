<?php

namespace App\Http\Controllers;

use App\Models\Conductor;
use App\Models\Pedido;
use App\Models\Viaje;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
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
                'conductor.user:id,name',
                'pedidos:id,viaje_id,code,cliente_id,estado,rango_peso,total_usd',
                'pedidos.cliente:id,name',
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
                ] : null,
                'pedidos' => $viaje->pedidos->map(fn (Pedido $pedido): array => [
                    'id' => $pedido->id,
                    'code' => $pedido->code,
                    'estado' => $pedido->estado,
                    'rango_peso' => $pedido->rango_peso,
                    'peso_kg' => $pedido->pesoEstimadoKg(),
                    'total_usd' => $pedido->total_usd,
                    'cliente' => $pedido->cliente?->name,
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
                ->with('user:id,name')
                ->orderBy('placa')
                ->get(['id', 'usuario_id', 'placa', 'peso_maximo_kg']),
            'pedidosDisponibles' => Pedido::query()
                ->with('cliente:id,name')
                ->orderBy('code')
                ->get(['id', 'code', 'cliente_id', 'viaje_id', 'rango_peso'])
                ->map(fn (Pedido $pedido): array => [
                    'id' => $pedido->id,
                    'code' => $pedido->code,
                    'cliente' => $pedido->cliente?->name,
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

        DB::transaction(function () use ($validated, $pedidoIds): void {
            $viaje = new Viaje($validated);
            $viaje->code = $this->resolveCode($validated['code'] ?? null);
            $this->stampStatus($viaje);
            $viaje->save();

            $this->syncPedidos($viaje, $pedidoIds);
        });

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

        DB::transaction(function () use ($viaje, $validated, $pedidoIds): void {
            $viaje->fill($validated);

            if (filled($validated['code'] ?? null)) {
                $viaje->code = $validated['code'];
            }

            $this->stampStatus($viaje);
            $viaje->save();

            $this->syncPedidos($viaje, $pedidoIds);
        });

        return redirect()
            ->route('viajes.index')
            ->with('success', 'Viaje actualizado correctamente.');
    }

    /**
     * Delete the given trip. Its orders are kept and unassigned.
     */
    public function destroy(Viaje $viaje): RedirectResponse
    {
        $viaje->delete();

        return redirect()
            ->route('viajes.index')
            ->with('success', 'Viaje eliminado correctamente. Sus pedidos quedaron sin viaje.');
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

        $sequence = (int) Viaje::query()->max('id') + 1;

        do {
            $candidate = 'VJE-'.str_pad((string) $sequence, 6, '0', STR_PAD_LEFT);
            $sequence++;
        } while (Viaje::query()->where('code', $candidate)->exists());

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
