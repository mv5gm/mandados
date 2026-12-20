<?php

namespace App\Http\Controllers;

use App\Models\Conductor;
use App\Models\MetodoPago;
use App\Models\TipoMetodoPago;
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
            ->with(['conductor.user:id,name', 'tipoMetodoPago'])
            ->when($search !== '', function ($query) use ($search): void {
                $query->where(function ($query) use ($search): void {
                    $query->where('nombre', 'like', "%{$search}%")
                        ->orWhere('tipo', 'like', "%{$search}%")
                        ->orWhere('banco', 'like', "%{$search}%")
                        ->orWhere('titular', 'like', "%{$search}%")
                        ->orWhere('cedula', 'like', "%{$search}%")
                        ->orWhere('cuenta', 'like', "%{$search}%")
                        ->orWhere('tipo_cuenta', 'like', "%{$search}%")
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
                'tipo_cuenta' => $metodo->tipo_cuenta,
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
            'tipos' => TipoMetodoPago::opciones(soloActivos: false),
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

        $this->aplicarConfiguracionDelTipo($validated);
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

        $this->aplicarConfiguracionDelTipo($validated);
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
            ->with('success', 'Método de pago movido a la papelera correctamente.');
    }

    /**
     * Display a paginated listing of deleted payment methods.
     */
    public function trash(Request $request): Response
    {
        $search = $request->string('search')->trim()->toString();

        $metodos = MetodoPago::onlyTrashed()
            ->with(['conductor.user:id,name', 'tipoMetodoPago'])
            ->when($search !== '', function ($query) use ($search): void {
                $query->where(function ($query) use ($search): void {
                    $query->where('nombre', 'like', "%{$search}%")
                        ->orWhere('tipo', 'like', "%{$search}%")
                        ->orWhere('banco', 'like', "%{$search}%")
                        ->orWhere('titular', 'like', "%{$search}%");
                });
            })
            ->latest('deleted_at')
            ->paginate(10)
            ->withQueryString()
            ->through(fn (MetodoPago $metodo): array => [
                'id' => $metodo->id,
                'nombre' => $metodo->nombre,
                'tipo' => $metodo->tipo,
                'moneda' => $metodo->moneda,
                'es_empresa' => $metodo->es_empresa,
                'activo' => $metodo->activo,
                'deleted_at' => $metodo->deleted_at?->toIso8601String(),
                'conductor' => $metodo->conductor ? [
                    'nombre' => $metodo->conductor->user?->name,
                    'placa' => $metodo->conductor->placa,
                ] : null,
            ]);

        return Inertia::render('MetodosPago/Trash', [
            'metodos' => $metodos,
            'filters' => [
                'search' => $search,
            ],
        ]);
    }

    /**
     * Restore a soft-deleted payment method.
     */
    public function restore(MetodoPago $metodo): RedirectResponse
    {
        $metodo->restore();

        return redirect()
            ->route('metodos-pago.trash')
            ->with('success', 'Método de pago restaurado correctamente.');
    }

    /**
     * Permanently delete the given payment method.
     */
    public function forceDestroy(MetodoPago $metodo): RedirectResponse
    {
        $metodo->forceDelete();

        return redirect()
            ->route('metodos-pago.trash')
            ->with('success', 'Método de pago eliminado permanentemente.');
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
            'tipo' => [
                'required',
                'string',
                'max:30',
                Rule::exists('tipos_metodo_pago', 'codigo')->where('activo', true),
            ],
            'es_empresa' => ['required', 'boolean'],
            'conductor_id' => [
                'nullable',
                'integer',
                'exists:conductores,id',
                Rule::requiredIf(fn (): bool => ! $request->boolean('es_empresa')),
            ],
            'predeterminado' => ['sometimes', 'boolean'],
            'activo' => ['sometimes', 'boolean'],
        ];

        $tipo = TipoMetodoPago::query()
            ->where('codigo', $request->input('tipo'))
            ->where('activo', true)
            ->first();

        if ($tipo !== null) {
            $rules = [...$rules, ...$tipo->reglasCampos()];
        }

        if ($request->boolean('es_empresa')) {
            $rules['tipo'][] = Rule::unique('metodos_pago', 'tipo')
                ->where(fn ($query) => $query
                    ->where('es_empresa', true)
                    ->whereNull('deleted_at'))
                ->ignore($metodo?->id);
        }

        return $rules;
    }

    /**
     * Aplica la moneda, la referencia y los campos configurados para el tipo.
     *
     * @param  array<string, mixed>  $validated
     */
    private function aplicarConfiguracionDelTipo(array &$validated): void
    {
        $tipo = TipoMetodoPago::query()
            ->where('codigo', $validated['tipo'])
            ->firstOrFail();

        $validated['moneda'] = $tipo->moneda;
        $validated['referencia_requerida'] = (bool) $tipo->referencia_requerida;

        $claves = $tipo->clavesCampos();

        foreach (TipoMetodoPago::CAMPOS_DISPONIBLES as $campo) {
            if (! in_array($campo, $claves, true)) {
                $validated[$campo] = null;

                continue;
            }

            $valor = $validated[$campo] ?? null;
            $validated[$campo] = is_string($valor) ? trim($valor) : $valor;
        }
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
