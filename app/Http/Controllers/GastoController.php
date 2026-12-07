<?php

namespace App\Http\Controllers;

use App\Models\Gasto;
use App\Models\TasaCambio;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class GastoController extends Controller
{
    /**
     * Display a paginated listing of expenses.
     */
    public function index(Request $request): Response
    {
        $search = $request->string('search')->trim()->toString();
        $categoria = $request->string('categoria')->trim()->toString();
        $moneda = $request->string('moneda')->trim()->toString();
        $desde = $this->parseDate($request->input('desde'));
        $hasta = $this->parseDate($request->input('hasta'));

        $gastos = Gasto::query()
            ->with('creador:id,name')
            ->when($search !== '', function ($query) use ($search): void {
                $query->where(function ($query) use ($search): void {
                    $query->where('concepto', 'like', "%{$search}%")
                        ->orWhere('categoria', 'like', "%{$search}%")
                        ->orWhere('referencia', 'like', "%{$search}%")
                        ->orWhere('notas', 'like', "%{$search}%");
                });
            })
            ->when($categoria !== '', fn ($query) => $query->where('categoria', $categoria))
            ->when($moneda !== '', fn ($query) => $query->where('moneda', $moneda))
            ->when($desde !== null, fn ($query) => $query->whereDate('fecha', '>=', $desde))
            ->when($hasta !== null, fn ($query) => $query->whereDate('fecha', '<=', $hasta))
            ->latest('fecha')
            ->latest('id')
            ->paginate(12)
            ->withQueryString()
            ->through(fn (Gasto $gasto): array => $this->serializar($gasto));

        $inicioMes = now()->startOfMonth()->toDateString();
        $finMes = now()->endOfMonth()->toDateString();

        $stats = [
            'total_usd' => (float) Gasto::query()->sum('monto_usd'),
            'cantidad' => Gasto::query()->count(),
            'mes_usd' => (float) Gasto::query()
                ->whereBetween('fecha', [$inicioMes, $finMes])
                ->sum('monto_usd'),
            'hoy_usd' => (float) Gasto::query()
                ->whereDate('fecha', today()->toDateString())
                ->sum('monto_usd'),
        ];

        return Inertia::render('Gastos/Index', [
            'gastos' => $gastos,
            'stats' => $stats,
            'categorias' => collect(Gasto::CATEGORIAS)
                ->map(fn (string $label, string $value): array => [
                    'value' => $value,
                    'label' => $label,
                ])
                ->values(),
            'filters' => [
                'search' => $search,
                'categoria' => $categoria,
                'moneda' => $moneda,
                'desde' => $desde,
                'hasta' => $hasta,
            ],
        ]);
    }

    /**
     * Store a newly created expense.
     */
    public function store(Request $request): RedirectResponse
    {
        $validated = $this->validateRequest($request);

        $attributes = $this->attributes($validated);
        $attributes['creado_por'] = $request->user()->id;

        Gasto::query()->create($attributes);

        return redirect()
            ->route('gastos.index')
            ->with('success', 'Gasto registrado correctamente.');
    }

    /**
     * Update the given expense.
     */
    public function update(Request $request, Gasto $gasto): RedirectResponse
    {
        $validated = $this->validateRequest($request);

        $gasto->update($this->attributes($validated));

        return redirect()
            ->route('gastos.index')
            ->with('success', 'Gasto actualizado correctamente.');
    }

    /**
     * Delete the given expense.
     */
    public function destroy(Gasto $gasto): RedirectResponse
    {
        $gasto->delete();

        return redirect()
            ->route('gastos.index')
            ->with('success', 'Gasto eliminado correctamente.');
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
            'categoria' => ['required', Rule::in(array_keys(Gasto::CATEGORIAS))],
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
            'categoria' => $validated['categoria'],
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
     * Resolve the exchange rate for a Bs expense.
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
    private function serializar(Gasto $gasto): array
    {
        return [
            'id' => $gasto->id,
            'fecha' => $gasto->fecha?->toDateString(),
            'categoria' => $gasto->categoria,
            'categoria_label' => Gasto::CATEGORIAS[$gasto->categoria] ?? $gasto->categoria,
            'concepto' => $gasto->concepto,
            'monto' => (float) $gasto->monto,
            'moneda' => $gasto->moneda,
            'tasa' => $gasto->tasa === null ? null : (float) $gasto->tasa,
            'monto_usd' => (float) $gasto->monto_usd,
            'referencia' => $gasto->referencia,
            'notas' => $gasto->notas,
            'creado_por' => $gasto->creador?->name,
            'created_at' => $gasto->created_at?->toIso8601String(),
        ];
    }
}
