<?php

namespace App\Http\Controllers;

use App\Models\MetodoPago;
use App\Models\Pago;
use App\Models\Pedido;
use App\Models\TasaCambio;
use App\Support\MetodosPagoEmpresa;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class IngresoController extends Controller
{
    /**
     * Display a paginated listing of incomes (order payments).
     */
    public function index(Request $request): Response
    {
        $search = $request->string('search')->trim()->toString();
        $estado = $request->string('estado')->trim()->toString();
        $moneda = $request->string('moneda')->trim()->toString();

        $ingresos = Pago::query()
            ->with([
                'pedido:id,code,cliente_id,total_usd',
                'pedido.cliente:id,name',
                'cliente:id,name',
            ])
            ->when($search !== '', function ($query) use ($search): void {
                $query->where(function ($query) use ($search): void {
                    $query->where('referencia', 'like', "%{$search}%")
                        ->orWhere('metodo', 'like', "%{$search}%")
                        ->orWhere('banco', 'like', "%{$search}%")
                        ->orWhereHas('pedido', fn ($pedido) => $pedido
                            ->where('code', 'like', "%{$search}%"))
                        ->orWhereHas('cliente', fn ($cliente) => $cliente
                            ->where('name', 'like', "%{$search}%"));
                });
            })
            ->when($estado !== '', fn ($query) => $query->where('estado', $estado))
            ->when($moneda !== '', fn ($query) => $query->where('moneda', $moneda))
            ->latest('id')
            ->paginate(12)
            ->withQueryString()
            ->through(fn (Pago $pago): array => $this->serializar($pago));

        $stats = [
            'total_usd' => (float) Pago::query()
                ->whereNotIn('estado', [Pago::ESTADO_RECHAZADO, Pago::ESTADO_REEMBOLSADO])
                ->sum('monto_usd'),
            'cantidad' => Pago::query()->count(),
            'verificados' => Pago::query()->where('estado', Pago::ESTADO_VERIFICADO)->count(),
            'pendientes' => Pago::query()
                ->whereIn('estado', [Pago::ESTADO_PENDIENTE, Pago::ESTADO_ENVIADO])
                ->count(),
        ];

        return Inertia::render('Ingresos/Index', [
            'ingresos' => $ingresos,
            'stats' => $stats,
            'pedidos' => Pedido::query()
                ->with('cliente:id,name')
                ->latest('id')
                ->limit(300)
                ->get(['id', 'code', 'cliente_id', 'total_usd'])
                ->map(fn (Pedido $pedido): array => [
                    'id' => $pedido->id,
                    'code' => $pedido->code,
                    'cliente' => $pedido->cliente?->name,
                    'total_usd' => (float) $pedido->total_usd,
                ])
                ->values(),
            'metodos' => $this->metodos(),
            'estados' => collect(Pago::ESTADOS)
                ->map(fn (string $label, string $value): array => [
                    'value' => $value,
                    'label' => $label,
                ])
                ->values(),
            'filters' => [
                'search' => $search,
                'estado' => $estado,
                'moneda' => $moneda,
            ],
        ]);
    }

    /**
     * Store a newly created income.
     */
    public function store(Request $request): RedirectResponse
    {
        $validated = $this->validateRequest($request);

        $this->save($validated, $request);

        return redirect()
            ->route('ingresos.index')
            ->with('success', 'Ingreso registrado correctamente.');
    }

    /**
     * Update the given income.
     */
    public function update(Request $request, Pago $ingreso): RedirectResponse
    {
        $validated = $this->validateRequest($request);

        $this->save($validated, $request, $ingreso);

        return redirect()
            ->route('ingresos.index')
            ->with('success', 'Ingreso actualizado correctamente.');
    }

    /**
     * Delete the given income.
     */
    public function destroy(Pago $ingreso): RedirectResponse
    {
        $pedido = $ingreso->pedido;

        $ingreso->delete();

        if ($pedido !== null) {
            $this->syncPedidoPaymentStatus($pedido);
        }

        return redirect()
            ->route('ingresos.index')
            ->with('success', 'Ingreso eliminado correctamente.');
    }

    /**
     * Validation rules shared by create and update.
     *
     * @return array<string, mixed>
     */
    private function validateRequest(Request $request): array
    {
        return $request->validate([
            'pedido_id' => ['required', 'integer', 'exists:pedidos,id'],
            'metodo' => ['required', 'string', Rule::in(array_keys(MetodoPago::tipos()))],
            'monto' => ['required', 'numeric', 'min:0.01'],
            'tasa' => ['nullable', 'numeric', 'min:0.0001'],
            'referencia' => ['nullable', 'string', 'max:60'],
            'banco' => ['nullable', 'string', 'max:60'],
            'telefono_pagante' => ['nullable', 'string', 'max:30'],
            'estado' => ['required', Rule::in(array_keys(Pago::ESTADOS))],
        ]);
    }

    /**
     * Persist the income and keep the order payment status in sync.
     *
     * @param  array<string, mixed>  $validated
     */
    private function save(array $validated, Request $request, ?Pago $pago = null): Pago
    {
        $metodo = MetodosPagoEmpresa::todos()[$validated['metodo']] ?? null;

        if ($metodo === null && $validated['metodo'] === MetodoPago::TIPO_PAGO_MOVIL) {
            $metodo = [
                'label' => MetodoPago::nombrePorTipo(MetodoPago::TIPO_PAGO_MOVIL),
                'moneda' => 'VES',
                'referencia_requerida' => false,
                'datos' => [],
            ];
        }

        if ($metodo === null) {
            throw ValidationException::withMessages([
                'metodo' => 'Selecciona un método de pago válido.',
            ]);
        }

        $moneda = $metodo['moneda'];
        $monto = round((float) $validated['monto'], 2);
        $tasa = 1.0;
        $montoUsd = $monto;

        $referencia = $this->text($validated['referencia'] ?? null);

        if ($metodo['referencia_requerida'] && $referencia === null) {
            throw ValidationException::withMessages([
                'referencia' => 'La referencia de la transacción es obligatoria para este método.',
            ]);
        }

        if ($moneda === 'VES') {
            $tasa = $this->resolveRate($validated['tasa'] ?? null);

            if ($tasa === null) {
                throw ValidationException::withMessages([
                    'tasa' => 'Debes indicar una tasa de cambio válida para el monto en bolívares.',
                ]);
            }

            $montoUsd = round($monto / $tasa, 2);
        }

        $pedido = Pedido::query()->findOrFail($validated['pedido_id']);

        $attributes = [
            'pedido_id' => $pedido->id,
            'cliente_id' => $pedido->cliente_id,
            'metodo' => $validated['metodo'],
            'moneda' => $moneda,
            'monto' => $monto,
            'tasa' => $tasa,
            'monto_usd' => $montoUsd,
            'referencia' => $referencia,
            'banco' => $this->text($validated['banco'] ?? null),
            'telefono_pagante' => $this->text($validated['telefono_pagante'] ?? null),
            'estado' => $validated['estado'],
        ];

        return DB::transaction(function () use ($attributes, $request, $pago, $pedido): Pago {
            if ($attributes['estado'] === Pago::ESTADO_VERIFICADO) {
                $attributes['verificado_por'] = $request->user()->id;
                $attributes['verificado_el'] = $pago?->verificado_el ?? now();
            } else {
                $attributes['verificado_por'] = null;
                $attributes['verificado_el'] = null;
            }

            if ($attributes['estado'] !== Pago::ESTADO_RECHAZADO) {
                $attributes['motivo_rechazo'] = null;
            }

            $pedidoAnterior = $pago?->pedido;

            if ($pago !== null) {
                $pago->update($attributes);
                $pago->refresh();
            } else {
                $pago = Pago::query()->create($attributes);
            }

            if ($pedidoAnterior !== null && $pedidoAnterior->id !== $pedido->id) {
                $this->syncPedidoPaymentStatus($pedidoAnterior);
            }

            $this->syncPedidoPaymentStatus($pedido);

            return $pago;
        });
    }

    /**
     * Resolve the exchange rate for a Bs payment.
     */
    private function resolveRate(mixed $rate): ?float
    {
        if ($rate !== null && $rate !== '' && (float) $rate > 0) {
            return (float) $rate;
        }

        $current = TasaCambio::actual('USD')?->tasa;

        return $current === null ? null : (float) $current;
    }

    /**
     * Recalculate the payment status of an order from its payments.
     */
    private function syncPedidoPaymentStatus(Pedido $pedido): void
    {
        $pagos = $pedido->pagos()
            ->whereNotIn('estado', [Pago::ESTADO_RECHAZADO, Pago::ESTADO_REEMBOLSADO])
            ->get(['monto_usd', 'estado']);

        $pagado = (float) $pagos->sum('monto_usd');
        $total = (float) $pedido->total_usd;

        if ($pagado <= 0) {
            $estado = Pedido::PAYMENT_PENDING;
        } elseif ($pagado + 0.01 >= $total && $pagos->every(
            fn (Pago $pago): bool => $pago->estado === Pago::ESTADO_VERIFICADO,
        )) {
            $estado = Pedido::PAYMENT_VERIFIED;
        } else {
            $estado = Pedido::PAYMENT_SUBMITTED;
        }

        if ($pedido->estado_pago !== $estado) {
            $pedido->estado_pago = $estado;
            $pedido->save();
        }
    }

    /**
     * @return array<int, array{
     *     value: string,
     *     label: string,
     *     moneda: string,
     *     referencia_requerida: bool,
     *     datos: array<int, array{label: string, value: string}>
     * }>
     */
    private function metodos(): array
    {
        return collect(MetodosPagoEmpresa::todos())
            ->map(fn (array $detalles, string $value): array => [
                'value' => $value,
                'label' => $detalles['label'],
                'moneda' => $detalles['moneda'],
                'referencia_requerida' => $detalles['referencia_requerida'],
                'datos' => $detalles['datos'],
            ])
            ->values()
            ->all();
    }

    /**
     * @return array<string, mixed>
     */
    private function serializar(Pago $pago): array
    {
        $metodo = MetodosPagoEmpresa::todos()[$pago->metodo] ?? null;

        return [
            'id' => $pago->id,
            'pedido_id' => $pago->pedido_id,
            'pedido_code' => $pago->pedido?->code,
            'cliente' => $pago->cliente?->name ?? $pago->pedido?->cliente?->name,
            'metodo' => $pago->metodo,
            'metodo_label' => $metodo['label'] ?? MetodoPago::nombrePorTipo($pago->metodo),
            'moneda' => $pago->moneda,
            'monto' => (float) $pago->monto,
            'tasa' => $pago->tasa === null ? null : (float) $pago->tasa,
            'monto_usd' => (float) $pago->monto_usd,
            'referencia' => $pago->referencia,
            'banco' => $pago->banco,
            'telefono_pagante' => $pago->telefono_pagante,
            'estado' => $pago->estado,
            'verificado_el' => $pago->verificado_el?->toIso8601String(),
            'fecha' => $pago->created_at?->toDateString(),
            'created_at' => $pago->created_at?->toIso8601String(),
        ];
    }

    private function text(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $value = trim($value);

        return $value === '' ? null : $value;
    }
}
