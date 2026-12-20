<?php

namespace App\Http\Controllers;

use App\Models\Pedido;
use App\Models\User;
use App\Models\Viaje;
use App\Support\CartaAutorizacion;
use App\Support\MetodosPagoEmpresa;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class PedidoController extends Controller
{
    /**
     * Display a paginated listing of orders.
     */
    public function index(Request $request): Response
    {
        $search = $request->string('search')->trim()->toString();
        $estado = $request->string('estado')->trim()->toString();
        $tipoServicio = $request->string('tipo_servicio')->trim()->toString();

        $orders = Pedido::query()
            ->with([
                'cliente:id,name,email',
                'viaje:id,code,conductor_id',
                'viaje.conductor:id,usuario_id,placa',
                'viaje.conductor.user:id,name',
            ])
            ->when($search !== '', function ($query) use ($search): void {
                $query->where(function ($query) use ($search): void {
                    $query->where('code', 'like', "%{$search}%")
                        ->orWhere('tracking_mrw', 'like', "%{$search}%")
                        ->orWhere('remitente', 'like', "%{$search}%")
                        ->orWhere('sector_entrega', 'like', "%{$search}%");
                });
            })
            ->when($estado !== '', fn ($query) => $query->where('estado', $estado))
            ->when($tipoServicio !== '', fn ($query) => $query->where('tipo_servicio', $tipoServicio))
            ->latest('id')
            ->paginate(10)
            ->withQueryString()
            ->through(fn (Pedido $order): array => [
                'id' => $order->id,
                'code' => $order->code,
                'cliente_id' => $order->cliente_id,
                'viaje_id' => $order->viaje_id,
                'tipo_servicio' => $order->tipo_servicio,
                'estado' => $order->estado,
                'tracking_mrw' => $order->tracking_mrw,
                'remitente' => $order->remitente,
                'rango_peso' => $order->rango_peso,
                'tipo_paquete' => $order->tipo_paquete,
                'tipo_seguro' => $order->tipo_seguro,
                'valor_declarado_usd' => $order->valor_declarado_usd,
                'tarifa_seguro_usd' => $order->tarifa_seguro_usd,
                'sector_entrega' => $order->sector_entrega,
                'calle_entrega' => $order->calle_entrega,
                'referencia_entrega' => $order->referencia_entrega,
                'fecha_recogida_agendada' => $order->fecha_recogida_agendada?->toDateString(),
                'pin_entrega' => $order->pin_entrega,
                'tarifa_base_usd' => $order->tarifa_base_usd,
                'total_usd' => $order->total_usd,
                'tasa_cambio' => $order->tasa_cambio,
                'total_ves' => $order->total_ves,
                'metodo_pago' => $order->metodo_pago,
                'estado_pago' => $order->estado_pago,
                'notas' => $order->notas,
                'created_at' => $order->created_at?->toIso8601String(),
                'cliente' => $order->cliente?->only(['id', 'name', 'email']),
                'viaje' => $order->viaje ? [
                    'id' => $order->viaje->id,
                    'code' => $order->viaje->code,
                    'conductor' => $order->viaje->conductor ? [
                        'id' => $order->viaje->conductor->id,
                        'placa' => $order->viaje->conductor->placa,
                        'name' => $order->viaje->conductor->user?->name,
                    ] : null,
                ] : null,
            ]);

        $stats = [
            'total' => Pedido::query()->count(),
            'recibidos' => Pedido::query()->where('estado', Pedido::STATUS_RECEIVED)->count(),
            'en_trayecto' => Pedido::query()->where('estado', Pedido::STATUS_IN_TRANSIT)->count(),
            'entregados' => Pedido::query()->where('estado', Pedido::STATUS_DELIVERED)->count(),
        ];

        return Inertia::render('Pedidos/Index', [
            'orders' => $orders,
            'stats' => $stats,
            'clients' => User::query()
                ->role('cliente')
                ->orderBy('name')
                ->get(['id', 'name', 'email']),
            'viajes' => Viaje::query()
                ->with('conductor.user:id,name')
                ->orderByDesc('id')
                ->get(['id', 'code', 'conductor_id']),
            'metodosPago' => collect(MetodosPagoEmpresa::all())
                ->map(fn (array $metodo, string $tipo): array => [
                    'value' => $tipo,
                    'label' => $metodo['label'],
                ])
                ->values(),
            'filters' => [
                'search' => $search,
                'estado' => $estado,
                'tipo_servicio' => $tipoServicio,
            ],
        ]);
    }

    /**
     * Store a newly created order.
     */
    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate($this->rules());

        $order = new Pedido($validated);
        $order->code = $this->resolveCode($validated['code'] ?? null);
        $this->applyTotals($order);
        $this->stampStatus($order);
        $order->save();

        return redirect()
            ->route('orders.index')
            ->with('success', 'Pedido creado correctamente.');
    }

    /**
     * Update the given order.
     */
    public function update(Request $request, Pedido $order): RedirectResponse
    {
        $validated = $request->validate($this->rules($order));

        $order->fill($validated);

        if (filled($validated['code'] ?? null)) {
            $order->code = $validated['code'];
        }

        $this->applyTotals($order);
        $this->stampStatus($order);
        $order->save();

        return redirect()
            ->route('orders.index')
            ->with('success', 'Pedido actualizado correctamente.');
    }

    /**
     * Delete the given order.
     */
    public function destroy(Pedido $order): RedirectResponse
    {
        $order->delete();

        return redirect()
            ->route('orders.index')
            ->with('success', 'Pedido movido a la papelera correctamente.');
    }

    /**
     * Display a paginated listing of deleted orders.
     */
    public function trash(Request $request): Response
    {
        $search = $request->string('search')->trim()->toString();

        $orders = Pedido::onlyTrashed()
            ->with([
                'cliente:id,name,email',
                'viaje' => fn ($query) => $query->withTrashed()->select(['id', 'code']),
            ])
            ->when($search !== '', function ($query) use ($search): void {
                $query->where(function ($query) use ($search): void {
                    $query->where('code', 'like', "%{$search}%")
                        ->orWhere('tracking_mrw', 'like', "%{$search}%")
                        ->orWhere('remitente', 'like', "%{$search}%")
                        ->orWhere('sector_entrega', 'like', "%{$search}%");
                });
            })
            ->latest('deleted_at')
            ->paginate(10)
            ->withQueryString()
            ->through(fn (Pedido $order): array => [
                'id' => $order->id,
                'code' => $order->code,
                'tracking_mrw' => $order->tracking_mrw,
                'remitente' => $order->remitente,
                'sector_entrega' => $order->sector_entrega,
                'tipo_servicio' => $order->tipo_servicio,
                'estado' => $order->estado,
                'total_usd' => $order->total_usd,
                'deleted_at' => $order->deleted_at?->toIso8601String(),
                'cliente' => $order->cliente?->only(['id', 'name', 'email']),
                'viaje' => $order->viaje?->only(['id', 'code']),
            ]);

        return Inertia::render('Pedidos/Trash', [
            'orders' => $orders,
            'filters' => [
                'search' => $search,
            ],
        ]);
    }

    /**
     * Restore a soft-deleted order.
     */
    public function restore(Pedido $order): RedirectResponse
    {
        $order->restore();

        return redirect()
            ->route('orders.trash')
            ->with('success', 'Pedido restaurado correctamente.');
    }

    /**
     * Permanently delete the given order.
     */
    public function forceDestroy(Pedido $order): RedirectResponse
    {
        $order->forceDelete();

        return redirect()
            ->route('orders.trash')
            ->with('success', 'Pedido eliminado permanentemente.');
    }

    /**
     * Download the authorization letter that allows the assigned driver to
     * collect the order from an MRW agency on behalf of the client.
     */
    public function cartaAutorizacion(Request $request, Pedido $order): HttpResponse
    {
        $pdf = CartaAutorizacion::generar($order, $request);

        return $pdf->download("carta-autorizacion-{$order->code}.pdf");
    }

    /**
     * Validation rules for creating and updating orders.
     *
     * @return array<string, mixed>
     */
    private function rules(?Pedido $order = null): array
    {
        return [
            'code' => [
                'nullable',
                'string',
                'max:20',
                Rule::unique('pedidos', 'code')->ignore($order?->id),
            ],
            'cliente_id' => ['required', 'integer', 'exists:users,id'],
            'viaje_id' => ['nullable', 'integer', 'exists:viajes,id'],
            'tipo_servicio' => ['required', Rule::in([
                Pedido::SERVICE_TYPE_STANDARD,
                Pedido::SERVICE_TYPE_EXPRESS,
            ])],
            'estado' => ['required', Rule::in([
                Pedido::STATUS_RECEIVED,
                Pedido::STATUS_VALIDATING,
                Pedido::STATUS_APPROVED,
                Pedido::STATUS_ASSIGNED,
                Pedido::STATUS_PICKUP_IN_PROGRESS,
                Pedido::STATUS_PICKED_UP,
                Pedido::STATUS_IN_TRANSIT,
                Pedido::STATUS_DELIVERED,
                Pedido::STATUS_CANCELLED,
            ])],
            'tracking_mrw' => ['required', 'string', 'max:60'],
            'remitente' => ['nullable', 'string', 'max:120'],
            'rango_peso' => ['required', Rule::in([
                Pedido::WEIGHT_UNDER_2,
                Pedido::WEIGHT_2_5,
                Pedido::WEIGHT_5_10,
            ])],
            'tipo_paquete' => ['required', Rule::in([
                Pedido::PACKAGE_ENVELOPE,
                Pedido::PACKAGE_MEDIUM_BOX,
                Pedido::PACKAGE_LARGE_BOX,
            ])],
            'tipo_seguro' => ['required', Rule::in([
                Pedido::INSURANCE_BASIC,
                Pedido::INSURANCE_EXTENDED,
            ])],
            'valor_declarado_usd' => ['nullable', 'numeric', 'min:0'],
            'tarifa_seguro_usd' => ['nullable', 'numeric', 'min:0'],
            'sector_entrega' => ['required', 'string', 'max:120'],
            'calle_entrega' => ['nullable', 'string', 'max:160'],
            'referencia_entrega' => ['nullable', 'string', 'max:1000'],
            'fecha_recogida_agendada' => ['nullable', 'date'],
            'pin_entrega' => ['nullable', 'digits:4'],
            'tarifa_base_usd' => ['required', 'numeric', 'min:0'],
            'total_usd' => ['required', 'numeric', 'min:0'],
            'tasa_cambio' => ['nullable', 'numeric', 'min:0'],
            'metodo_pago' => ['nullable', Rule::in(array_keys(MetodosPagoEmpresa::todos()))],
            'estado_pago' => ['required', Rule::in([
                Pedido::PAYMENT_PENDING,
                Pedido::PAYMENT_SUBMITTED,
                Pedido::PAYMENT_VERIFIED,
                Pedido::PAYMENT_REJECTED,
                Pedido::PAYMENT_REFUNDED,
            ])],
            'notas' => ['nullable', 'string', 'max:2000'],
        ];
    }

    /**
     * Generate a unique order code when none is supplied.
     */
    private function resolveCode(?string $code): string
    {
        if (filled($code)) {
            return $code;
        }

        // Incluir pedidos eliminados lógicamente: el índice único de `code`
        // también los considera, así que no se puede reutilizar su código.
        $sequence = 1;

        $codes = Pedido::withTrashed()
            ->where('code', 'like', 'MND-%')
            ->pluck('code');

        foreach ($codes as $code) {
            $number = (int) substr((string) $code, 4);
            if ($number >= $sequence) {
                $sequence = $number + 1;
            }
        }

        do {
            $candidate = 'MND-'.str_pad((string) $sequence, 6, '0', STR_PAD_LEFT);
            $sequence++;
        } while (Pedido::withTrashed()->where('code', $candidate)->exists());

        return $candidate;
    }

    /**
     * Calculate derived totals and commissions.
     */
    private function applyTotals(Pedido $order): void
    {
        $total = (float) $order->total_usd;

        if ($order->tasa_cambio !== null) {
            $order->total_ves = round($total * (float) $order->tasa_cambio, 2);
        }

        $driverPercent = (float) ($order->comision_conductor_porc ?: 75);
        $platformPercent = (float) ($order->comision_plataforma_porc ?: 25);

        $order->ganancia_conductor_usd = round($total * $driverPercent / 100, 2);
        $order->ganancia_plataforma_usd = round($total * $platformPercent / 100, 2);
        $order->tarifa_seguro_usd = $order->tarifa_seguro_usd ?? 0;
    }

    /**
     * Set the timestamp that matches the order status when missing.
     */
    private function stampStatus(Pedido $order): void
    {
        $timestamps = [
            Pedido::STATUS_APPROVED => 'aprobado_el',
            Pedido::STATUS_ASSIGNED => 'asignado_el',
            Pedido::STATUS_PICKED_UP => 'recogido_el',
            Pedido::STATUS_IN_TRANSIT => 'en_trayecto_el',
            Pedido::STATUS_DELIVERED => 'entregado_el',
            Pedido::STATUS_CANCELLED => 'cancelado_el',
        ];

        $column = $timestamps[$order->estado] ?? null;

        if ($column !== null && $order->{$column} === null) {
            $order->{$column} = now();
        }
    }
}
