<?php

namespace App\Http\Controllers\Api;

use App\Actions\SanitizarImagen;
use App\Http\Controllers\Controller;
use App\Models\Ajuste;
use App\Models\DocumentoPedido;
use App\Models\MetodoPago;
use App\Models\Pago;
use App\Models\Pedido;
use App\Models\TasaCambio;
use App\Models\User;
use App\Models\Viaje;
use App\Support\MetodosPagoEmpresa;
use App\Support\Roles;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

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
            ->with([
                'cliente:id,name,email',
                'viaje:id,code,conductor_id',
                'viaje.conductor:id,usuario_id',
                'viaje.conductor.user:id,name',
            ])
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

        if ($pedido->pagos()->exists()) {
            throw ValidationException::withMessages([
                'pedido' => 'No se puede eliminar un pedido si ya tiene pagos registrados.',
            ]);
        }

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
            'fotos.*.max' => 'Cada foto del pedido debe pesar menos de 5 MB.',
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
            'lat_entrega' => ['nullable', 'numeric', 'between:-90,90'],
            'lon_entrega' => ['nullable', 'numeric', 'between:-180,180'],
            'fecha_recogida_agendada' => ['nullable', 'date_format:Y-m-d'],
            'metodo_pago' => ['nullable', Rule::in(array_keys(MetodosPagoEmpresa::all()))],
            'notas' => ['nullable', 'string', 'max:2000'],
            // Validamos el tipo de archivo; el tamaño se sanea (redimensiona/comprime) al guardar.
            'fotos' => ['nullable', 'array', 'max:8'],
            'fotos.*' => ['file', 'image', 'max:5120'],
        ];
    }

    /**
     * Guarda fotos del pedido (saneadas a <=500KB) en el almacenamiento de fotos
     * (disco uploads_disk, por defecto storage/app/public) y las registra como documentos.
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

            $ruta = $sanitizer->guardar($file, 'uploads/pedidos/'.$pedido->id, 'fotos');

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
        $pedido->loadMissing([
            'cliente:id,name,email,foto_perfil',
            'viaje:id,code,conductor_id',
            'viaje.conductor:id,usuario_id',
            'viaje.conductor.user:id,name,foto_perfil',
            'documentos:id,pedido_id,tipo,path,created_at',
            'pagos',
        ]);

        $fotos = $pedido->documentos
            ->where('tipo', 'foto_pedido')
            ->values()
            ->map(fn (DocumentoPedido $doc): array => [
                'id' => $doc->id,
                'url' => $doc->urlPublica() ?? '',
            ])->all();

        $user = request()->user();
        $pagos = $pedido->pagos->sortByDesc('id')->values();
        $pagado = round((float) $pagos
            ->filter(fn (Pago $pago): bool => ! in_array($pago->estado, [
                Pago::ESTADO_RECHAZADO,
                Pago::ESTADO_REEMBOLSADO,
            ], true))
            ->sum(fn (Pago $pago): float => (float) $pago->monto_usd), 2);
        $saldo = round(max(0, (float) $pedido->total_usd - $pagado), 2);
        $conductorId = $pedido->viaje?->conductor_id;
        $conductorNombre = $pedido->viaje?->conductor?->user?->name;
        $esConductorAsignado = $user !== null
            && Roles::isConductor($user)
            && $conductorId !== null
            && Roles::conductorId($user) === (int) $conductorId;
        $esClienteDueno = $user !== null
            && ! Roles::isColector($user)
            && ! Roles::isConductor($user)
            && (int) $pedido->cliente_id === (int) $user->id;
        $puedeRegistrarPago = ($esClienteDueno || $esConductorAsignado)
            && $pedido->estado !== Pedido::STATUS_CANCELLED
            && $conductorId !== null
            && $saldo > 0.01;
        $puedeConfirmarPago = $esConductorAsignado
            && $pagos->contains(
                fn (Pago $pago): bool => in_array($pago->estado, [
                    Pago::ESTADO_PENDIENTE,
                    Pago::ESTADO_ENVIADO,
                ], true),
            );

        return [
            'id' => $pedido->id,
            'code' => $pedido->code,
            'cliente_id' => $pedido->cliente_id,
            'cliente_nombre' => $pedido->cliente?->name,
            'cliente_email' => $pedido->cliente?->email,
            'cliente_foto_url' => $pedido->cliente?->foto_perfil_url,
            'viaje_id' => $pedido->viaje_id,
            'viaje_code' => $pedido->viaje?->code,
            'conductor_id' => $conductorId,
            'conductor_nombre' => $conductorNombre,
            'conductor_foto_url' => $pedido->viaje?->conductor?->user?->foto_perfil_url,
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
            'lat_entrega' => $pedido->lat_entrega,
            'lon_entrega' => $pedido->lon_entrega,
            'fecha_recogida_agendada' => $pedido->fecha_recogida_agendada?->toDateString(),
            'metodo_pago' => $pedido->metodo_pago,
            'estado_pago' => $pedido->estado_pago,
            'total_pagado_usd' => number_format($pagado, 2, '.', ''),
            'saldo_usd' => number_format($saldo, 2, '.', ''),
            'puede_pagar' => $esClienteDueno
                && $pedido->estado !== Pedido::STATUS_CANCELLED
                && $conductorId !== null
                && $saldo > 0.01,
            'puede_registrar_pago' => $puedeRegistrarPago,
            'puede_confirmar_pago' => $puedeConfirmarPago,
            'pagos' => $pagos->map(fn (Pago $pago): array => [
                'id' => $pago->id,
                'metodo' => $pago->metodo,
                'metodo_label' => MetodoPago::nombrePorTipo($pago->metodo),
                'moneda' => $pago->moneda,
                'monto' => number_format((float) $pago->monto, 2, '.', ''),
                'monto_usd' => number_format((float) $pago->monto_usd, 2, '.', ''),
                'referencia' => $pago->referencia,
                'estado' => $pago->estado,
                'estado_label' => Pago::ESTADOS[$pago->estado] ?? $pago->estado,
                'motivo_rechazo' => $pago->motivo_rechazo,
                'created_at' => $pago->created_at?->toIso8601String(),
                'verificado_el' => $pago->verificado_el?->toIso8601String(),
            ])->all(),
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
