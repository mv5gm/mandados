<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\MetodoPago;
use App\Models\TipoMetodoPago;
use App\Support\Roles;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Administración de las cuentas de cobro del conductor autenticado.
 *
 * El alcance siempre se deriva del token: un conductor no puede consultar,
 * crear ni modificar métodos de pago de otro conductor.
 */
class MetodoPagoController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $conductorId = $this->conductorId($request);

        $metodos = MetodoPago::query()
            ->with('tipoMetodoPago')
            ->where('es_empresa', false)
            ->where('conductor_id', $conductorId)
            ->orderByDesc('predeterminado')
            ->orderBy('nombre')
            ->get()
            ->map(fn (MetodoPago $metodo): array => $this->payload($metodo));

        return response()->json(['metodos' => $metodos]);
    }

    /**
     * Catálogo de tipos y monedas disponibles para el formulario móvil.
     */
    public function options(): JsonResponse
    {
        return response()->json([
            'tipos' => TipoMetodoPago::opciones(),
            'monedas' => [
                ['value' => 'USD', 'label' => 'Dólares (USD)'],
                ['value' => 'VES', 'label' => 'Bolívares (VES)'],
            ],
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $conductorId = $this->conductorId($request);
        $validated = $request->validate($this->rules($request), $this->messages());
        $this->aplicarConfiguracionDelTipo($validated);

        $metodo = new MetodoPago($validated);
        $metodo->es_empresa = false;
        $metodo->conductor_id = $conductorId;
        $metodo->predeterminado = $request->boolean('predeterminado');
        $metodo->activo = $request->has('activo') ? $request->boolean('activo') : true;
        $metodo->save();

        $this->actualizarPredeterminado($metodo);

        return response()->json([
            'message' => 'Método de pago creado correctamente.',
            'metodo' => $this->payload($metodo->fresh()),
        ], 201);
    }

    public function show(Request $request, MetodoPago $metodo): JsonResponse
    {
        $this->ensureOwnership($request, $metodo);

        return response()->json(['metodo' => $this->payload($metodo)]);
    }

    public function update(Request $request, MetodoPago $metodo): JsonResponse
    {
        $this->ensureOwnership($request, $metodo);
        $validated = $request->validate($this->rules($request), $this->messages());
        $this->aplicarConfiguracionDelTipo($validated);

        $metodo->fill($validated);
        $metodo->predeterminado = $request->has('predeterminado')
            ? $request->boolean('predeterminado')
            : $metodo->predeterminado;
        $metodo->activo = $request->has('activo')
            ? $request->boolean('activo')
            : $metodo->activo;
        $metodo->save();

        $this->actualizarPredeterminado($metodo);

        return response()->json([
            'message' => 'Método de pago actualizado correctamente.',
            'metodo' => $this->payload($metodo->fresh()),
        ]);
    }

    public function destroy(Request $request, MetodoPago $metodo): JsonResponse
    {
        $this->ensureOwnership($request, $metodo);

        $metodo->delete();

        return response()->json(['message' => 'Método de pago eliminado correctamente.']);
    }

    /**
     * @return array<string, mixed>
     */
    private function rules(Request $request): array
    {
        $rules = [
            'nombre' => ['required', 'string', 'max:120'],
            'tipo' => [
                'required',
                'string',
                'max:30',
                Rule::exists('tipos_metodo_pago', 'codigo')->where('activo', true),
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

        return $rules;
    }

    /**
     * Aplica moneda, referencia y campos configurados para el tipo elegido.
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
     * @return array<string, string>
     */
    private function messages(): array
    {
        return [
            'nombre.required' => 'El nombre del método es obligatorio.',
            'tipo.required' => 'Selecciona el tipo de método de pago.',
            'tipo.exists' => 'Selecciona un tipo de método de pago válido.',
            'email.email' => 'Ingresa un correo válido.',
        ];
    }

    private function conductorId(Request $request): int
    {
        abort_unless(
            Roles::isConductor($request->user()),
            403,
            'Este módulo está disponible solo para los conductores.',
        );

        $conductorId = Roles::conductorId($request->user());

        abort_if(
            $conductorId === null,
            403,
            'Tu cuenta no tiene un perfil de conductor asociado.',
        );

        return $conductorId;
    }

    private function ensureOwnership(Request $request, MetodoPago $metodo): void
    {
        abort_if(
            $metodo->es_empresa
                || (int) $metodo->conductor_id !== $this->conductorId($request),
            403,
            'Este método de pago no pertenece a tu cuenta.',
        );
    }

    /**
     * Mantiene un único método predeterminado por conductor.
     */
    private function actualizarPredeterminado(MetodoPago $metodo): void
    {
        if (! $metodo->predeterminado) {
            return;
        }

        MetodoPago::query()
            ->where('es_empresa', false)
            ->where('conductor_id', $metodo->conductor_id)
            ->where('id', '!=', $metodo->id)
            ->update(['predeterminado' => false]);
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(MetodoPago $metodo): array
    {
        return [
            'id' => $metodo->id,
            'nombre' => $metodo->nombre,
            'tipo' => $metodo->tipo,
            'tipo_label' => MetodoPago::nombrePorTipo($metodo->tipo),
            'moneda' => $metodo->moneda,
            'conductor_id' => $metodo->conductor_id,
            'referencia_requerida' => (bool) $metodo->referencia_requerida,
            'banco' => $metodo->banco,
            'titular' => $metodo->titular,
            'cedula' => $metodo->cedula,
            'cuenta' => $metodo->cuenta,
            'tipo_cuenta' => $metodo->tipo_cuenta,
            'telefono' => $metodo->telefono,
            'email' => $metodo->email,
            'id_billetera' => $metodo->id_billetera,
            'predeterminado' => (bool) $metodo->predeterminado,
            'activo' => (bool) $metodo->activo,
            'datos' => $metodo->datosDePago(),
            'created_at' => $metodo->created_at?->toIso8601String(),
            'updated_at' => $metodo->updated_at?->toIso8601String(),
        ];
    }
}
