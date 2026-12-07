<?php

namespace App\Http\Controllers\Api;

use App\Actions\SanitizarImagen;
use App\Http\Controllers\Controller;
use App\Models\Ajuste;
use App\Models\DocumentoPedido;
use App\Models\Pedido;
use App\Models\TasaCambio;
use App\Models\User;
use App\Models\Viaje;
use App\Support\MetodosPagoEmpresa;
use App\Support\Roles;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

class PedidoController extends Controller
{
    /**
     * Collectors see every order; clients only see their own orders.
     */
    public function index(Request $request): JsonResponse
    {
        $query = Pedido::query();

        if (! Roles::isColector($request->user())) {
            if (Roles::isConductor($request->user())) {
                $query->whereIn('viaje_id', Roles::assignedViajeIds($request->user()) ?: [-1]);
            } else {
                $query->where('cliente_id', $request->user()->id);
            }
        }

        $pedidos = $query
            ->with(['cliente:id,name,email', 'viaje:id,code'])
            ->latest('id')
            ->get()
            ->map(fn (Pedido $pedido): array => $this->payload($pedido));

        return response()->json(['pedidos' => $pedidos]);
    }

    /**
     * Catalog options used by the mobile form.
     */
    public function options(Request $request): JsonResponse
    {
        $options = [
            'tipos_servicio' => [
                ['value' => 'estandar', 'label' => 'Estándar'],
                ['value' => Pedido::SERVICE_TYPE_EXPRESS, 'label' => 'Express'],
            ],
            'rangos_peso' => [
                ['value' => Pedido::WEIGHT_UNDER_2, 'label' => 'Menos de 2 kg'],
                ['value' => Pedido::WEIGHT_2_5, 'label' => 'Entre 2 y 5 kg'],
                ['value' => Pedido::WEIGHT_5_10, 'label' => 'Entre 5 y 10 kg'],
            ],
            'tipos_paquete' => [
                ['value' => Pedido::PACKAGE_ENVELOPE, 'label' => 'Sobre'],
                ['value' => Pedido::PACKAGE_MEDIUM_BOX, 'label' => 'Caja mediana'],
                ['value' => Pedido::PACKAGE_LARGE_BOX, 'label' => 'Caja grande'],
            ],
            'tipos_seguro' => [
                ['value' => 'basico', 'label' => 'Básico'],
                ['value' => Pedido::INSURANCE_EXTENDED, 'label' => 'Ampliado'],
            ],
            'metodos_pago' => array_map(
                fn (array $metodo): array => [
                    'value' => $metodo['value'],
                    'label' => $metodo['label'],
                ],
                MetodosPagoEmpresa::opciones(),
            ),
            'tasa_cambio' => TasaCambio::actual('USD')?->tasa,
        ];

        // Estos catálogos son exclusivos del panel Colector.
        if (Roles::isColector($request->user())) {
            $options['clientes'] = User::query()
                ->where('status', User::STATUS_ACTIVE)
                ->orderBy('name')
                ->get(['id', 'name', 'email'])
                ->map(fn (User $user): array => [
                    'value' => (string) $user->id,
                    'label' => "{$user->name} ({$user->email})",
                ]);
            $options['viajes'] = Viaje::query()
                ->orderByDesc('id')
                ->get(['id', 'code'])
                ->map(fn (Viaje $viaje): array => [
                    'value' => (string) $viaje->id,
                    'label' => $viaje->code,
                ]);
            $options['estados'] = [
                ['value' => Pedido::STATUS_RECEIVED, 'label' => 'Recibido'],
                ['value' => Pedido::STATUS_VALIDATING, 'label' => 'Validando'],
                ['value' => Pedido::STATUS_APPROVED, 'label' => 'Aprobado'],
                ['value' => Pedido::STATUS_ASSIGNED, 'label' => 'Asignado'],
                ['value' => Pedido::STATUS_PICKUP_IN_PROGRESS, 'label' => 'Recogida en progreso'],
                ['value' => Pedido::STATUS_PICKED_UP, 'label' => 'Recogido'],
                ['value' => Pedido::STATUS_IN_TRANSIT, 'label' => 'En trayecto'],
                ['value' => Pedido::STATUS_DELIVERED, 'label' => 'Entregado'],
                ['value' => Pedido::STATUS_CANCELLED, 'label' => 'Cancelado'],
            ];
            $options['estados_pago'] = [
                ['value' => Pedido::PAYMENT_PENDING, 'label' => 'Pendiente'],
                ['value' => Pedido::PAYMENT_SUBMITTED, 'label' => 'Enviado'],
                ['value' => Pedido::PAYMENT_VERIFIED, 'label' => 'Verificado'],
                ['value' => Pedido::PAYMENT_REJECTED, 'label' => 'Rechazado'],
                ['value' => Pedido::PAYMENT_REFUNDED, 'label' => 'Reembolsado'],
            ];
        }

        return response()->json($options);
    }

    /**
     * Create an order for the authenticated client.
     */
    public function store(Request $request): JsonResponse
    {
        abort_if(
            Roles::isConductor($request->user()),
            403,
            'Tu rol solo puede consultar los pedidos asignados.',
        );

        $this->normalize($request);

        if (! Roles::isColector($request->user())) {
            $this->restrictToClientFields($request);
            $request->merge(['cliente_id' => $request->user()->id]);
        }

        $validated = $request->validate($this->rules(), $this->messages());

        $pedido = new Pedido($validated);
        $pedido->code = $this->resolveCode();
        $pedido->estado = $validated['estado'] ?? Pedido::STATUS_RECEIVED;
        $pedido->estado_pago = $validated['estado_pago'] ?? Pedido::PAYMENT_PENDING;
        $pedido->aceptacion_terminos_el = now();

        $this->applyPricing($pedido);
        $pedido->save();
        $this->guardarFotos($request, $pedido);

        return response()->json([
            'message' => 'Pedido creado correctamente.',
            'pedido' => $this->payload($pedido),
        ], 201);
    }

    /**
     * Show one of the authenticated client's orders.
     */
    public function show(Request $request, Pedido $pedido): JsonResponse
    {
        $this->ensureOwner($request, $pedido);

        return response()->json(['pedido' => $this->payload($pedido)]);
    }

    /**
     * Update one of the authenticated client's orders.
     */
    public function update(Request $request, Pedido $pedido): JsonResponse
    {
        $this->ensureOwner($request, $pedido);
        abort_if(
            Roles::isConductor($request->user()),
            403,
            'Tu rol solo puede consultar los pedidos asignados.',
        );
        abort_if(
            ! Roles::isColector($request->user())
                && $pedido->estado === Pedido::STATUS_PICKED_UP,
            403,
            'No se puede editar un pedido cuando el conductor lo ha recogido.',
        );
        $this->normalize($request);

        if (! Roles::isColector($request->user())) {
            $this->restrictToClientFields($request);
            $request->merge(['cliente_id' => $pedido->cliente_id]);
        }

        $validated = $request->validate($this->rules(), $this->messages());
        $pedido->fill($validated);

        $this->applyPricing($pedido);
        $pedido->save();
        $this->guardarFotos($request, $pedido);

        return response()->json([
            'message' => 'Pedido actualizado correctamente.',
            'pedido' => $this->payload($pedido),
        ]);
    }

    /**
     * Delete one of the authenticated client's orders.
     */
    public function destroy(Request $request, Pedido $pedido): JsonResponse
    {
        $this->ensureOwner($request, $pedido);
        abort_if(
            Roles::isConductor($request->user()),
            403,
            'Tu rol solo puede consultar los pedidos asignados.',
        );
        abort_if(
            ! Roles::isColector($request->user())
                && $pedido->estado === Pedido::STATUS_PICKED_UP,
            403,
            'No se puede eliminar un pedido cuando el conductor lo ha recogido.',
        );
        $pedido->delete();

        return response()->json(['message' => 'Pedido eliminado correctamente.']);
    }

    /**
     * Clients can only see and edit their own orders.
     */
    private function ensureOwner(Request $request, Pedido $pedido): void
    {
        if (Roles::isColector($request->user())) {
            return;
        }

        if (Roles::isConductor($request->user())) {
            abort_unless(
                $pedido->viaje_id !== null
                    && in_array(
                        (int) $pedido->viaje_id,
                        Roles::assignedViajeIds($request->user()),
                        true,
                    ),
                403,
                'Este pedido no está asignado a tu conductor.',
            );

            return;
        }

        abort_unless(
            $pedido->cliente_id === $request->user()->id,
            403,
            'Este pedido no pertenece a tu cuenta.',
        );
    }

    /**
     * Fields managed only by the Colector panel are ignored for clients.
     */
    private function restrictToClientFields(Request $request): void
    {
        foreach (['cliente_id', 'viaje_id', 'estado', 'estado_pago'] as $field) {
            $request->request->remove($field);
        }
    }

    /**
     * Accept unaccented aliases from mobile clients.
     */
    private function normalize(Request $request): void
    {
        $aliases = [
            'tipo_servicio' => ['estandar' => Pedido::SERVICE_TYPE_STANDARD],
            'tipo_seguro' => ['basico' => Pedido::INSURANCE_BASIC],
        ];

        foreach ($aliases as $field => $values) {
            $value = $request->input($field);
            if (is_string($value) && isset($values[$value])) {
                $request->merge([$field => $values[$value]]);
            }
        }
    }

    /**
     * @return array<string, string>
     */
    private function messages(): array
    {
        return [
            'required' => 'Este campo es obligatorio.',
            'cliente_id.required' => 'Selecciona el cliente del pedido.',
            'cliente_id.exists' => 'El cliente seleccionado no existe.',
            'viaje_id.exists' => 'El viaje seleccionado no existe.',
            'tracking_mrw.required' => 'El número de tracking es obligatorio.',
            'sector_entrega.required' => 'El sector de entrega es obligatorio.',
            'in' => 'Selecciona una opción válida.',
            'date_format' => 'La fecha debe tener el formato AAAA-MM-DD.',
            'numeric' => 'Ingresa un número válido.',
            'min' => 'El valor no puede ser negativo.',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function rules(): array
    {
        return [
            'cliente_id' => ['required', 'integer', 'exists:users,id'],
            'viaje_id' => ['nullable', 'integer', 'exists:viajes,id'],
            'estado' => ['nullable', Rule::in([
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
            'estado_pago' => ['nullable', Rule::in([
                Pedido::PAYMENT_PENDING,
                Pedido::PAYMENT_SUBMITTED,
                Pedido::PAYMENT_VERIFIED,
                Pedido::PAYMENT_REJECTED,
                Pedido::PAYMENT_REFUNDED,
            ])],
            'tracking_mrw' => ['required', 'string', 'max:60'],
            'remitente' => ['nullable', 'string', 'max:120'],
            'descripcion' => ['nullable', 'string', 'max:500'],
            'tipo_servicio' => ['required', Rule::in([
                Pedido::SERVICE_TYPE_STANDARD,
                Pedido::SERVICE_TYPE_EXPRESS,
            ])],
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
            'sector_entrega' => ['required', 'string', 'max:120'],
            'calle_entrega' => ['nullable', 'string', 'max:160'],
            'referencia_entrega' => ['nullable', 'string', 'max:1000'],
            'fecha_recogida_agendada' => ['nullable', 'date_format:Y-m-d'],
            'metodo_pago' => ['nullable', Rule::in(array_keys(MetodosPagoEmpresa::all()))],
            'notas' => ['nullable', 'string', 'max:2000'],
            // Validamos solo que sean imágenes; el tamaño se sanea (redimensiona/comprime) al guardar.
            'fotos' => ['nullable', 'array', 'max:8'],
            'fotos.*' => ['file', 'image'],
        ];
    }

    /**
     * Guarda fotos del pedido en public/ (saneadas a <=500KB) y las registra como documentos.
     */
    private function guardarFotos(Request $request, Pedido $pedido): void
    {
        if (! $request->hasFile('fotos')) {
            return;
        }

        $files = $request->file('fotos');
        $files = is_array($files) ? $files : [$files];
        $sanitizer = app(SanitizarImagen::class);

        foreach ($files as $file) {
            if (! $file) {
                continue;
            }

            $ruta = $sanitizer->guardarEnPublic($file, 'pedidos/'.$pedido->id, 'fotos');

            $pedido->documentos()->create([
                'tipo' => 'foto_pedido',
                'path' => $ruta,
                'estado' => DocumentoPedido::ESTADO_PENDIENTE,
                'subido_por' => $request->user()?->id,
            ]);
        }
    }

    private function resolveCode(): string
    {
        $lastCode = Pedido::query()
            ->where('code', 'like', 'MND-%')
            ->orderByDesc('id')
            ->value('code');

        $sequence = $lastCode ? (int) substr($lastCode, 4) + 1 : 1;

        do {
            $candidate = 'MND-'.str_pad((string) $sequence, 6, '0', STR_PAD_LEFT);
            $sequence++;
        } while (Pedido::query()->where('code', $candidate)->exists());

        return $candidate;
    }

    /**
     * Prices are always calculated on the server so the client cannot tamper with them.
     */
    private function applyPricing(Pedido $pedido): void
    {
        $baseKey = $pedido->tipo_servicio === Pedido::SERVICE_TYPE_EXPRESS
            ? 'tarifa_express_usd'
            : 'tarifa_estandar_usd';
        $base = (float) (Ajuste::get($baseKey) ?? ($baseKey === 'tarifa_express_usd' ? 10 : 3.5));
        $insurancePercent = (float) (Ajuste::get('porc_recargo_seguro_ampliado') ?? 5);
        $insurance = $pedido->tipo_seguro === Pedido::INSURANCE_EXTENDED
            ? round(((float) ($pedido->valor_declarado_usd ?? 0)) * $insurancePercent / 100, 2)
            : 0;

        $tasa = TasaCambio::actual('USD')?->tasa;
        $platformPercent = (float) (Ajuste::get('comision_plataforma_porc') ?? 25);
        $driverPercent = (float) (Ajuste::get('comision_conductor_porc') ?? 75);

        $pedido->tarifa_base_usd = $base;
        $pedido->tarifa_seguro_usd = $insurance;
        $pedido->total_usd = round($base + $insurance, 2);
        $pedido->tasa_cambio = $tasa;
        $pedido->total_ves = $tasa !== null ? round($pedido->total_usd * (float) $tasa, 2) : null;
        $pedido->comision_plataforma_porc = $platformPercent;
        $pedido->comision_conductor_porc = $driverPercent;
        $pedido->ganancia_conductor_usd = round($pedido->total_usd * $driverPercent / 100, 2);
        $pedido->ganancia_plataforma_usd = round($pedido->total_usd * $platformPercent / 100, 2);
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(Pedido $pedido): array
    {
        $pedido->loadMissing(['cliente:id,name,email', 'viaje:id,code', 'documentos:id,pedido_id,tipo,path,created_at']);

        $fotos = $pedido->documentos
            ->where('tipo', 'foto_pedido')
            ->values()
            ->map(function ($doc): array {
                $path = ltrim((string) ($doc->path ?? $doc->ruta ?? ''), '/');
                $url = $path === '' ? '' : (is_file(public_path($path)) ? asset($path) : Storage::disk('public')->url($path));

                return [
                    'id' => $doc->id,
                    'url' => $url,
                ];
            })->all();

        return [
            'id' => $pedido->id,
            'code' => $pedido->code,
            'cliente_id' => $pedido->cliente_id,
            'cliente_nombre' => $pedido->cliente?->name,
            'cliente_email' => $pedido->cliente?->email,
            'viaje_id' => $pedido->viaje_id,
            'viaje_code' => $pedido->viaje?->code,
            'tipo_servicio' => $pedido->tipo_servicio === Pedido::SERVICE_TYPE_STANDARD
                ? 'estandar'
                : $pedido->tipo_servicio,
            'estado' => $pedido->estado,
            'tracking_mrw' => $pedido->tracking_mrw,
            'remitente' => $pedido->remitente,
            'descripcion' => $pedido->descripcion,
            'rango_peso' => $pedido->rango_peso,
            'tipo_paquete' => $pedido->tipo_paquete,
            'tipo_seguro' => $pedido->tipo_seguro === Pedido::INSURANCE_BASIC
                ? 'basico'
                : $pedido->tipo_seguro,
            'valor_declarado_usd' => $pedido->valor_declarado_usd,
            'tarifa_seguro_usd' => $pedido->tarifa_seguro_usd,
            'sector_entrega' => $pedido->sector_entrega,
            'calle_entrega' => $pedido->calle_entrega,
            'referencia_entrega' => $pedido->referencia_entrega,
            'fecha_recogida_agendada' => $pedido->fecha_recogida_agendada?->toDateString(),
            'metodo_pago' => $pedido->metodo_pago,
            'estado_pago' => $pedido->estado_pago,
            'notas' => $pedido->notas,
            'fotos' => $fotos,
            'tarifa_base_usd' => $pedido->tarifa_base_usd,
            'total_usd' => $pedido->total_usd,
            'tasa_cambio' => $pedido->tasa_cambio,
            'total_ves' => $pedido->total_ves,
            'created_at' => $pedido->created_at?->toIso8601String(),
            'updated_at' => $pedido->updated_at?->toIso8601String(),
        ];
    }
}
