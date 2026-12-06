<?php

namespace App\Http\Controllers;

use App\Models\TasaCambio;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class TasaCambioController extends Controller
{
    /**
     * Display a paginated listing of exchange rates.
     */
    public function index(Request $request): Response
    {
        $search = $request->string('search')->trim()->toString();
        $activo = $request->string('activo')->trim()->toString();

        $tasas = TasaCambio::query()
            ->with('creador:id,name')
            ->when($search !== '', function ($query) use ($search): void {
                $query->where(function ($query) use ($search): void {
                    $query->where('moneda', 'like', "%{$search}%")
                        ->orWhere('origen', 'like', "%{$search}%")
                        ->orWhere('tasa', 'like', "%{$search}%");
                });
            })
            ->when($activo === 'activo', fn ($query) => $query->activo())
            ->when($activo === 'inactivo', fn ($query) => $query->where('activo', false))
            ->latest('fecha_efectiva')
            ->latest('id')
            ->paginate(10)
            ->withQueryString()
            ->through(fn (TasaCambio $tasa): array => [
                'id' => $tasa->id,
                'moneda' => $tasa->moneda,
                'tasa' => $tasa->tasa,
                'origen' => $tasa->origen,
                'fecha_efectiva' => $tasa->fecha_efectiva?->toDateString(),
                'activo' => $tasa->activo,
                'creado_por' => $tasa->creador?->name,
                'created_at' => $tasa->created_at?->toIso8601String(),
            ]);

        $stats = [
            'total' => TasaCambio::query()->count(),
            'activas' => TasaCambio::query()->activo()->count(),
            'inactivas' => TasaCambio::query()->where('activo', false)->count(),
        ];

        return Inertia::render('TasasCambio/Index', [
            'tasas' => $tasas,
            'stats' => $stats,
            'filters' => [
                'search' => $search,
                'activo' => $activo,
            ],
        ]);
    }

    /**
     * Store a newly created exchange rate.
     */
    public function store(Request $request): RedirectResponse
    {
        $validated = $this->validateRequest($request);
        $validated['moneda'] = Str::upper($validated['moneda']);
        $validated['tasa'] = round((float) $validated['tasa'], 2);
        $validated['creado_por'] = $request->user()->id;

        TasaCambio::query()->create($validated);

        return redirect()
            ->route('tasas-cambio.index')
            ->with('success', 'Tasa de cambio creada correctamente.');
    }

    /**
     * Update the given exchange rate.
     */
    public function update(Request $request, TasaCambio $tasa): RedirectResponse
    {
        $validated = $this->validateRequest($request);
        $validated['moneda'] = Str::upper($validated['moneda']);
        $validated['tasa'] = round((float) $validated['tasa'], 2);

        $tasa->update($validated);

        return redirect()
            ->route('tasas-cambio.index')
            ->with('success', 'Tasa de cambio actualizada correctamente.');
    }

    /**
     * Delete the given exchange rate.
     */
    public function destroy(TasaCambio $tasa): RedirectResponse
    {
        $tasa->delete();

        return redirect()
            ->route('tasas-cambio.index')
            ->with('success', 'Tasa de cambio eliminada correctamente.');
    }

    /**
     * Validation rules shared by create and update.
     *
     * @return array<string, mixed>
     */
    private function validateRequest(Request $request): array
    {
        return $request->validate([
            'moneda' => ['required', 'string', 'size:3'],
            'tasa' => ['required', 'numeric', 'min:0.01'],
            'origen' => ['required', Rule::in([
                TasaCambio::ORIGEN_BCV,
                TasaCambio::ORIGEN_MANUAL,
            ])],
            'fecha_efectiva' => ['required', 'date'],
            'activo' => ['boolean'],
        ]);
    }
}
