<?php

namespace App\Http\Controllers;

use App\Models\Conductor;
use App\Models\Pedido;
use App\Models\Viaje;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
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
                'conductor:id,usuario_id,placa',
                'conductor.user:id,name',
                'pedidos:id,viaje_id,code,cliente_id,estado,total_usd',
                'pedidos.cliente:id,name',
            ])
            ->withCount('pedidos')
            ->withSum('pedidos', 'total_usd')
            ->when($search !== '', function ($query) use ($search): void {
                $query->where(function ($query) use ($search): void {
                    $query->where('code', 'like', "%{$search}%")
                        ->orWhereHas('conductor.user', fn ($query) => $query
                            ->where('name', 'like', "%{$search}%"))
                        ->orWhereHas('conductor', fn ($query) => $query
                            ->where('placa', 'like', "%{$search}%"));
                });
            })
            ->when($estado !== '', fn ($query) => $query->where('estado', $estado))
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
                    'name' => $viaje->conductor->user?->name,
                ] : null,
                'pedidos' => $viaje->pedidos->map(fn (Pedido $order): array => [
                    'id' => $order->id,
                    'code' => $order->code,
                    'estado' => $order->estado,
                    'total_usd' => $order->total_usd,
                    'cliente' => $order->cliente?->name,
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
                ->get(['id', 'usuario_id', 'placa']),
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

        $viaje = new Viaje($validated);
        $viaje->code = $this->resolveCode($validated['code'] ?? null);
        $this->stampStatus($viaje);
        $viaje->save();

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

        $viaje->fill($validated);

        if (filled($validated['code'] ?? null)) {
            $viaje->code = $validated['code'];
        }

        $this->stampStatus($viaje);
        $viaje->save();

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
        ];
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
