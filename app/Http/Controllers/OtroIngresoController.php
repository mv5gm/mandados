<?php

namespace App\Http\Controllers;

use App\Models\OtroIngreso;
use App\Models\TasaCambio;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class OtroIngresoController extends Controller
{
    /**
     * Display a paginated listing of external incomes.
     */
    public function index(Request $request): Response
    {
        $search = $request->string('search')->trim()->toString();
        $moneda = $request->string('moneda')->trim()->toString();
        $desde = $this->parseDate($request->input('desde'));
        $hasta = $this->parseDate($request->input('hasta'));

        $ingresos = OtroIngreso::query()
            ->with('creador:id,name')
            ->when($search !== '', function ($query) use ($search): void {
                $query->where(function ($query) use ($search): void {
                    $query->where('concepto', 'like', "%{$search}%")
                        ->orWhere('referencia', 'like', "%{$search}%")
                        ->orWhere('notas', 'like', "%{$search}%");
                });
            })
            ->when($moneda !== '', fn ($query) => $query->where('moneda', $moneda))
            ->when($desde !== null, fn ($query) => $query->whereDate('fecha', '>=', $desde))
            ->when($hasta !== null, fn ($query) => $query->whereDate('fecha', '<=', $hasta))
            ->latest('fecha')
            ->latest('id')
            ->paginate(12)
            ->withQueryString()
            ->through(fn (OtroIngreso $ingreso): array => $this->serializar($ingreso));

        $inicioMes = now()->startOfMonth()->toDateString();
        $finMes = now()->endOfMonth()->toDateString();

        $stats = [
            'total_usd' => (float) OtroIngreso::query()->sum('monto_usd'),
            'cantidad' => OtroIngreso::query()->count(),
            'mes_usd' => (float) OtroIngreso::query()
                ->whereBetween('fecha', [$inicioMes, $finMes])
                ->sum('monto_usd'),
            'hoy_usd' => (float) OtroIngreso::query()
                ->whereDate('fecha', today()->toDateString())
                ->sum('monto_usd'),
        ];

        return Inertia::render('OtrosIngresos/Index', [
            'ingresos' => $ingresos,
            'stats' => $stats,
            'filters' => [
                'search' => $search,
                'moneda' => $moneda,
                'desde' => $desde,
                'hasta' => $hasta,
            ],
        ]);
    }

    /**
     * Store a newly created external income.
     */
    public function store(Request $request): RedirectResponse
    {
        $validated = $this->validateRequest($request);

        $attributes = $this->attributes($validated);
        $attributes['creado_por'] = $request->user()->id;

        OtroIngreso::query()->create($attributes);

        return redirect()
            ->route('otros-ingresos.index')
            ->with('success', 'Ingreso externo registrado correctamente.');
    }

    /**
     * Update the given external income.
     */
    public function update(Request $request, OtroIngreso $otros_ingreso): RedirectResponse
    {
        $validated = $this->validateRequest($request);

        $otros_ingreso->update($this->attributes($validated));

        return redirect()
            ->route('otros-ingresos.index')
            ->with('success', 'Ingreso externo actualizado correctamente.');
    }

    /**
     * Delete the given external income.
     */
    public function destroy(OtroIngreso $otros_ingreso): RedirectResponse
    {
        $otros_ingreso->delete();

        return redirect()
            ->route('otros-ingresos.index')
            ->with('success', 'Ingreso externo eliminado correctamente.');
    }

    /**
     * Validation rules shared by create and update.
     *
     * @return array<string, mixed>
     */
    private function validateRequest(Request $request): array
    {
        return $request->validate([
            'fecha' => ['required', 'date'],
            'concepto' => ['required', 'string', 'max:150'],
            'monto' => ['required', 'numeric', 'min:0.01'],
            'moneda' => ['required', Rule::in(['USD', 'VES'])],
            'tasa' => ['nullable', 'numeric', 'min:0.0001'],
            'referencia' => ['nullable', 'string', 'max:60'],
            'notas' => ['nullable', 'string', 'max:1000'],
        ]);
    }

    /**
     * Normalize amounts and compute the USD equivalent.
     *
     * @param  array<string, mixed>  $validated
     * @return array<string, mixed>
     */
    private function attributes(array $validated): array
    {
        $moneda = (string) $validated['moneda'];
        $monto = round((float) $validated['monto'], 2);
        $tasa = 1.0;
        $montoUsd = $monto;

        if ($moneda === 'VES') {
            $tasa = $this->resolveRate($validated['tasa'] ?? null);

            if ($tasa === null) {
                throw ValidationException::withMessages([
                    'tasa' => 'Debes indicar una tasa de cambio válida para el monto en bolívares.',
                ]);
            }

            $montoUsd = round($monto / $tasa, 2);
        }

        return [
            'fecha' => Carbon::parse($validated['fecha'])->toDateString(),
            'concepto' => $validated['concepto'],
            'monto' => $monto,
            'moneda' => $moneda,
            'tasa' => $tasa,
            'monto_usd' => $montoUsd,
            'referencia' => $this->text($validated['referencia'] ?? null),
            'notas' => $this->text($validated['notas'] ?? null),
        ];
    }

    /**
     * Resolve the exchange rate for a Bs income.
     */
    private function resolveRate(mixed $rate): ?float
    {
        if ($rate !== null && $rate !== '' && (float) $rate > 0) {
            return (float) $rate;
        }

        $current = TasaCambio::actual('USD')?->tasa;

        return $current === null ? null : (float) $current;
    }

    private function parseDate(mixed $value): ?string
    {
        if (! is_string($value) || trim($value) === '') {
            return null;
        }

        try {
            return Carbon::parse($value)->toDateString();
        } catch (\Throwable) {
            return null;
        }
    }

    private function text(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $value = trim($value);

        return $value === '' ? null : $value;
    }

    /**
     * @return array<string, mixed>
     */
    private function serializar(OtroIngreso $ingreso): array
    {
        return [
            'id' => $ingreso->id,
            'fecha' => $ingreso->fecha?->toDateString(),
            'concepto' => $ingreso->concepto,
            'monto' => (float) $ingreso->monto,
            'moneda' => $ingreso->moneda,
            'tasa' => $ingreso->tasa === null ? null : (float) $ingreso->tasa,
            'monto_usd' => (float) $ingreso->monto_usd,
            'referencia' => $ingreso->referencia,
            'notas' => $ingreso->notas,
            'creado_por' => $ingreso->creador?->name,
            'created_at' => $ingreso->created_at?->toIso8601String(),
        ];
    }
}
