<?php

namespace App\Http\Controllers;

use App\Models\Conductor;
use App\Models\MetodoPago;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class MetodoPagoController extends Controller
{
    /**
     * Display a paginated listing of payment methods.
     */
    public function index(Request $request): Response
    {
        $search = $request->string('search')->trim()->toString();
        $ambito = $request->string('ambito')->trim()->toString();
        $activo = $request->string('activo')->trim()->toString();

        $metodos = MetodoPago::query()
            ->with(['conductor.user:id,name'])
            ->when($search !== '', function ($query) use ($search): void {
                $query->where(function ($query) use ($search): void {
                    $query->where('nombre', 'like', "%{$search}%")
                        ->orWhere('tipo', 'like', "%{$search}%")
                        ->orWhere('banco', 'like', "%{$search}%")
                        ->orWhere('titular', 'like', "%{$search}%")
                        ->orWhere('cedula', 'like', "%{$search}%")
                        ->orWhere('cuenta', 'like', "%{$search}%")
                        ->orWhere('telefono', 'like', "%{$search}%")
                        ->orWhere('email', 'like', "%{$search}%")
                        ->orWhere('id_billetera', 'like', "%{$search}%")
                        ->orWhereHas('conductor', fn ($query) => $query
                            ->where('placa', 'like', "%{$search}%"))
                        ->orWhereHas('conductor.user', fn ($query) => $query
                            ->where('name', 'like', "%{$search}%"));
                });
            })
            ->when($ambito === 'empresa', fn ($query) => $query->empresa())
            ->when($ambito === 'conductores', fn ($query) => $query->conductores())
            ->when($activo === 'activo', fn ($query) => $query->activo())
            ->when($activo === 'inactivo', fn ($query) => $query->where('activo', false))
            ->orderByDesc('es_empresa')
            ->orderBy('nombre')
            ->paginate(10)
            ->withQueryString()
            ->through(fn (MetodoPago $metodo): array => [
                'id' => $metodo->id,
                'nombre' => $metodo->nombre,
                'tipo' => $metodo->tipo,
                'moneda' => $metodo->moneda,
                'es_empresa' => $metodo->es_empresa,
                'conductor_id' => $metodo->conductor_id,
                'conductor' => $metodo->conductor ? [
                    'id' => $metodo->conductor->id,
                    'nombre' => $metodo->conductor->user?->name,
                    'placa' => $metodo->conductor->placa,
                ] : null,
                'referencia_requerida' => $metodo->referencia_requerida,
                'banco' => $metodo->banco,
                'titular' => $metodo->titular,
                'cedula' => $metodo->cedula,
                'cuenta' => $metodo->cuenta,
                'telefono' => $metodo->telefono,
                'email' => $metodo->email,
                'id_billetera' => $metodo->id_billetera,
                'predeterminado' => $metodo->predeterminado,
                'activo' => $metodo->activo,
                'datos' => $metodo->datosDePago(),
                'created_at' => $metodo->created_at?->toIso8601String(),
            ]);

        $stats = [
            'total' => MetodoPago::query()->count(),
            'empresa' => MetodoPago::query()->empresa()->count(),
            'conductores' => MetodoPago::query()->conductores()->count(),
            'activos' => MetodoPago::query()->activo()->count(),
        ];

        return Inertia::render('MetodosPago/Index', [
            'metodos' => $metodos,
            'stats' => $stats,
            'conductores' => Conductor::query()
                ->with('user:id,name')
                ->orderBy('id')
                ->get(['id', 'usuario_id', 'placa'])
                ->map(fn (Conductor $conductor): array => [
                    'id' => $conductor->id,
                    'nombre' => $conductor->user?->name ?? "Conductor {$conductor->id}",
                    'placa' => $conductor->placa,
                ])
                ->values(),
            'tipos' => collect(MetodoPago::tipos())
                ->map(fn (string $label, string $value): array => [
                    'value' => $value,
                    'label' => $label,
                ])
                ->values(),
            'filters' => [
                'search' => $search,
                'ambito' => $ambito,
                'activo' => $activo,
            ],
        ]);
    }

    /**
     * Store a newly created payment method.
     */
    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate($this->rules($request));

        $this->normalizar($validated, $request);

        $metodo = MetodoPago::query()->create($validated);

        $this->actualizarPredeterminado($metodo);

        return redirect()
            ->route('metodos-pago.index')
            ->with('success', 'Método de pago creado correctamente.');
    }

    /**
     * Update the given payment method.
     */
    public function update(Request $request, MetodoPago $metodo): RedirectResponse
    {
        $validated = $request->validate($this->rules($request, $metodo));

        $this->normalizar($validated, $request, $metodo);

        $metodo->update($validated);

        $this->actualizarPredeterminado($metodo);

        return redirect()
            ->route('metodos-pago.index')
            ->with('success', 'Método de pago actualizado correctamente.');
    }

    /**
     * Delete the given payment method.
     */
    public function destroy(MetodoPago $metodo): RedirectResponse
    {
        $metodo->delete();

        return redirect()
            ->route('metodos-pago.index')
            ->with('success', 'Método de pago eliminado correctamente.');
    }

    /**
     * Validation rules shared by create and update.
     *
     * @return array<string, mixed>
     */
    private function rules(Request $request, ?MetodoPago $metodo = null): array
    {
        $rules = [
            'nombre' => ['required', 'string', 'max:120'],
            'tipo' => ['required', 'string', 'max:30'],
            'es_empresa' => ['required', 'boolean'],
            'conductor_id' => [
                'nullable',
                'integer',
                'exists:conductores,id',
                Rule::requiredIf(fn (): bool => ! $request->boolean('es_empresa')),
            ],
            'moneda' => ['required', Rule::in(['USD', 'VES'])],
            'referencia_requerida' => ['sometimes', 'boolean'],
            'banco' => ['nullable', 'string', 'max:60'],
            'titular' => ['nullable', 'string', 'max:120'],
            'cedula' => ['nullable', 'string', 'max:20'],
            'cuenta' => ['nullable', 'string', 'max:60'],
            'telefono' => ['nullable', 'string', 'max:30'],
            'email' => ['nullable', 'email', 'max:255'],
            'id_billetera' => ['nullable', 'string', 'max:120'],
            'predeterminado' => ['sometimes', 'boolean'],
            'activo' => ['sometimes', 'boolean'],
        ];

        if ($request->boolean('es_empresa')) {
            $rules['tipo'][] = Rule::unique('metodos_pago', 'tipo')
                ->where(fn ($query) => $query->where('es_empresa', true))
                ->ignore($metodo?->id);
        }

        return $rules;
    }

    /**
     * Normalize scope, flags and optional driver values before saving.
     *
     * @param  array<string, mixed>  $validated
     */
    private function normalizar(array &$validated, Request $request, ?MetodoPago $metodo = null): void
    {
        $esEmpresa = $request->boolean('es_empresa');

        $validated['es_empresa'] = $esEmpresa;
        $validated['conductor_id'] = $esEmpresa ? null : ($validated['conductor_id'] ?? null);
        $validated['referencia_requerida'] = $request->boolean('referencia_requerida');
        $validated['predeterminado'] = $esEmpresa ? false : $request->boolean('predeterminado');

        if ($request->has('activo')) {
            $validated['activo'] = $request->boolean('activo');
        } elseif ($metodo === null) {
            $validated['activo'] = true;
        }
    }

    /**
     * Keep a single default method per driver.
     */
    private function actualizarPredeterminado(MetodoPago $metodo): void
    {
        if ($metodo->es_empresa || ! $metodo->predeterminado) {
            return;
        }

        MetodoPago::query()
            ->where('es_empresa', false)
            ->where('conductor_id', $metodo->conductor_id)
            ->where('id', '!=', $metodo->id)
            ->update(['predeterminado' => false]);
    }
}
