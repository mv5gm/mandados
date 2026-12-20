<?php

namespace Tests\Feature;

use App\Models\Conductor;
use App\Models\MetodoPago;
use App\Models\Pago;
use App\Models\Pedido;
use App\Models\User;
use App\Models\Viaje;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class PagoPedidoApiTest extends TestCase
{
    use RefreshDatabase;

    private User $conductorUser;

    private User $cliente;

    private Conductor $conductor;

    private Viaje $viaje;

    private Pedido $pedido;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(DatabaseSeeder::class);

        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->conductorUser = User::query()->where('email', 'motorizado@example.com')->firstOrFail();
        $this->cliente = User::query()->where('email', 'cliente@example.com')->firstOrFail();
        $this->conductor = Conductor::query()->where('placa', 'V-12345')->firstOrFail();

        $this->viaje = Viaje::factory()->create([
            'conductor_id' => $this->conductor->id,
            'estado' => Viaje::ESTADO_ABIERTO,
        ]);

        $this->pedido = Pedido::factory()->create([
            'cliente_id' => $this->cliente->id,
            'viaje_id' => $this->viaje->id,
            'estado' => Pedido::STATUS_ASSIGNED,
            'estado_pago' => Pedido::PAYMENT_PENDING,
            'total_usd' => 10,
            'tasa_cambio' => 41,
            'total_ves' => 410,
        ]);
    }

    public function test_el_cliente_ve_los_metodos_y_datos_de_pago_del_conductor_asignado(): void
    {
        $transferencia = $this->metodoConductor('transferencia_ves', 'VES', true, [
            'banco' => 'Banesco',
            'cuenta' => '0134-0000-0000-0000-0000',
            'titular' => 'José Martínez',
        ]);

        MetodoPago::factory()->create([
            'nombre' => 'Método inactivo',
            'activo' => false,
        ]);

        Sanctum::actingAs($this->cliente, ['*']);

        $response = $this->getJson(route('api.pedidos.pago.show', $this->pedido))
            ->assertOk()
            ->assertJsonPath('es_cliente', true)
            ->assertJsonPath('es_conductor', false)
            ->assertJsonPath('puede_registrar_pago', true)
            ->assertJsonPath('pedido.total_usd', '10.00')
            ->assertJsonPath('pedido.saldo_usd', '10.00')
            ->assertJsonPath('pedido.conductor_nombre', $this->conductorUser->name);

        $metodos = collect($response->json('metodos'));

        $this->assertCount(1, $metodos);
        $this->assertSame((string) $transferencia->id, $metodos[0]['value']);
        $this->assertSame('transferencia_ves', $metodos[0]['tipo']);
        $this->assertSame('VES', $metodos[0]['moneda']);
        $this->assertTrue($metodos[0]['referencia_requerida']);
        $this->assertSame(
            '0134-0000-0000-0000-0000',
            collect($metodos[0]['datos'])->firstWhere('label', 'Número de cuenta')['value'],
        );
    }

    public function test_otro_cliente_no_puede_ver_las_opciones_de_pago_del_pedido(): void
    {
        $otroCliente = User::factory()->create();
        $otroCliente->syncRoles([Role::findByName('cliente', 'web')]);

        Sanctum::actingAs($otroCliente, ['*']);

        $this->getJson(route('api.pedidos.pago.show', $this->pedido))->assertForbidden();
    }

    public function test_el_cliente_registra_el_pago_y_el_conductor_lo_confirma(): void
    {
        $metodo = $this->metodoConductor('transferencia_ves', 'VES', true);

        Sanctum::actingAs($this->cliente, ['*']);

        $response = $this->postJson(route('api.pedidos.pagos.store', $this->pedido), [
            'metodo_id' => $metodo->id,
            'referencia' => 'TRF-999',
        ]);

        $response->assertCreated()
            ->assertJsonPath('pago.estado', Pago::ESTADO_ENVIADO)
            ->assertJsonPath('estado_pago', Pedido::PAYMENT_SUBMITTED)
            ->assertJsonPath('saldo_usd', '0.00');

        $this->assertDatabaseHas('pagos', [
            'pedido_id' => $this->pedido->id,
            'metodo' => 'transferencia_ves',
            'moneda' => 'VES',
            'monto' => '410.00',
            'tasa' => '41.0000',
            'monto_usd' => '10.00',
            'referencia' => 'TRF-999',
            'estado' => Pago::ESTADO_ENVIADO,
            'verificado_por' => null,
        ]);
        $this->assertSame(Pedido::PAYMENT_SUBMITTED, $this->pedido->fresh()->estado_pago);

        $pago = Pago::query()->where('pedido_id', $this->pedido->id)->firstOrFail();

        Sanctum::actingAs($this->conductorUser, ['*']);

        $this->patchJson(route('api.pedidos.pagos.confirmar', [$this->pedido, $pago]))
            ->assertOk()
            ->assertJsonPath('pago.estado', Pago::ESTADO_VERIFICADO)
            ->assertJsonPath('estado_pago', Pedido::PAYMENT_VERIFIED)
            ->assertJsonPath('saldo_usd', '0.00');

        $this->assertDatabaseHas('pagos', [
            'id' => $pago->id,
            'estado' => Pago::ESTADO_VERIFICADO,
            'verificado_por' => $this->conductorUser->id,
        ]);
        $this->assertSame(Pedido::PAYMENT_VERIFIED, $this->pedido->fresh()->estado_pago);
    }

    public function test_el_conductor_puede_registrar_un_pago_recibido_sin_que_el_cliente_lo_registre(): void
    {
        $metodo = $this->metodoConductor('efectivo_usd', 'USD', false, [
            'banco' => null,
            'cuenta' => null,
            'titular' => null,
        ]);

        Sanctum::actingAs($this->conductorUser, ['*']);

        $this->postJson(route('api.pedidos.pagos.store', $this->pedido), [
            'metodo_id' => $metodo->id,
        ])
            ->assertCreated()
            ->assertJsonPath('pago.estado', Pago::ESTADO_VERIFICADO)
            ->assertJsonPath('estado_pago', Pedido::PAYMENT_VERIFIED)
            ->assertJsonPath('saldo_usd', '0.00');

        $this->assertDatabaseHas('pagos', [
            'pedido_id' => $this->pedido->id,
            'metodo' => 'efectivo_usd',
            'moneda' => 'USD',
            'monto' => '10.00',
            'monto_usd' => '10.00',
            'estado' => Pago::ESTADO_VERIFICADO,
            'verificado_por' => $this->conductorUser->id,
        ]);
    }

    public function test_el_pago_exige_referencia_si_el_metodo_la_requiere(): void
    {
        $metodo = $this->metodoConductor('transferencia_ves', 'VES', true);

        Sanctum::actingAs($this->cliente, ['*']);

        $this->postJson(route('api.pedidos.pagos.store', $this->pedido), [
            'metodo_id' => $metodo->id,
        ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('referencia');

        $this->assertSame(0, Pago::query()->where('pedido_id', $this->pedido->id)->count());
    }

    public function test_otro_conductor_no_puede_confirmar_ni_registrar_pagos_del_pedido(): void
    {
        $metodo = $this->metodoConductor('transferencia_ves', 'VES', true);
        $pago = Pago::factory()->create([
            'pedido_id' => $this->pedido->id,
            'cliente_id' => $this->cliente->id,
            'metodo' => 'transferencia_ves',
            'estado' => Pago::ESTADO_ENVIADO,
        ]);

        $otroUsuario = User::factory()->create();
        $otroUsuario->syncRoles([Role::findByName('conductor', 'web')]);
        Conductor::factory()->aprobado()->create(['usuario_id' => $otroUsuario->id]);

        Sanctum::actingAs($otroUsuario, ['*']);

        $this->getJson(route('api.pedidos.pago.show', $this->pedido))->assertForbidden();
        $this->postJson(route('api.pedidos.pagos.store', $this->pedido), [
            'metodo_id' => $metodo->id,
            'referencia' => 'X',
        ])->assertForbidden();
        $this->patchJson(route('api.pedidos.pagos.confirmar', [$this->pedido, $pago]))->assertForbidden();
        $this->patchJson(route('api.pedidos.pagos.rechazar', [$this->pedido, $pago]))->assertForbidden();
    }

    public function test_el_conductor_puede_rechazar_un_pago_y_el_cliente_puede_registrar_otro(): void
    {
        $metodo = $this->metodoConductor('transferencia_ves', 'VES', true);

        Sanctum::actingAs($this->cliente, ['*']);
        $this->postJson(route('api.pedidos.pagos.store', $this->pedido), [
            'metodo_id' => $metodo->id,
            'referencia' => 'MAL-1',
        ])->assertCreated();

        $pago = Pago::query()->where('pedido_id', $this->pedido->id)->firstOrFail();

        Sanctum::actingAs($this->conductorUser, ['*']);
        $this->patchJson(route('api.pedidos.pagos.rechazar', [$this->pedido, $pago]), [
            'motivo' => 'No aparece en el banco.',
        ])
            ->assertOk()
            ->assertJsonPath('pago.estado', Pago::ESTADO_RECHAZADO)
            ->assertJsonPath('estado_pago', Pedido::PAYMENT_PENDING)
            ->assertJsonPath('saldo_usd', '10.00');

        $this->assertDatabaseHas('pagos', [
            'id' => $pago->id,
            'estado' => Pago::ESTADO_RECHAZADO,
            'motivo_rechazo' => 'No aparece en el banco.',
        ]);

        Sanctum::actingAs($this->cliente, ['*']);
        $this->getJson(route('api.pedidos.pago.show', $this->pedido))
            ->assertOk()
            ->assertJsonPath('puede_registrar_pago', true);
    }

    public function test_el_listado_y_detalle_del_pedido_exponen_el_boton_de_pago_para_el_cliente(): void
    {
        $this->metodoConductor('transferencia_ves', 'VES', true);

        Sanctum::actingAs($this->cliente, ['*']);

        $this->getJson(route('api.pedidos.show', $this->pedido))
            ->assertOk()
            ->assertJsonPath('pedido.puede_pagar', true)
            ->assertJsonPath('pedido.saldo_usd', '10.00');

        $this->getJson(route('api.pedidos.index'))
            ->assertOk()
            ->assertJsonPath('pedidos.0.puede_pagar', true);
    }

    public function test_el_detalle_del_viaje_expone_el_comprobante_del_pago_del_cliente(): void
    {
        $metodo = $this->metodoConductor('transferencia_ves', 'VES', true);

        Sanctum::actingAs($this->cliente, ['*']);

        $this->postJson(route('api.pedidos.pagos.store', $this->pedido), [
            'metodo_id' => $metodo->id,
            'referencia' => 'TRF-COMPROBANTE-777',
        ])->assertCreated();

        Sanctum::actingAs($this->conductorUser, ['*']);

        $this->getJson(route('api.viajes.show', $this->viaje))
            ->assertOk()
            ->assertJsonPath('viaje.pedidos.0.estado_pago', Pedido::PAYMENT_SUBMITTED)
            ->assertJsonPath('viaje.pedidos.0.saldo_usd', '0.00')
            ->assertJsonPath('viaje.pedidos.0.pagos.0.referencia', 'TRF-COMPROBANTE-777')
            ->assertJsonPath('viaje.pedidos.0.pagos.0.metodo_label', 'Transferencia Bs')
            ->assertJsonPath('viaje.pedidos.0.pagos.0.estado', Pago::ESTADO_ENVIADO)
            ->assertJsonPath('viaje.pedidos.0.pagos.0.estado_label', 'Enviado');
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function metodoConductor(
        string $tipo,
        string $moneda,
        bool $referenciaRequerida,
        array $attributes = [],
    ): MetodoPago {
        return MetodoPago::factory()->create([
            'conductor_id' => $this->conductor->id,
            'nombre' => 'Método del conductor',
            'tipo' => $tipo,
            'moneda' => $moneda,
            'referencia_requerida' => $referenciaRequerida,
            'activo' => true,
            'banco' => $attributes['banco'] ?? 'Banesco',
            'cuenta' => $attributes['cuenta'] ?? '0134-0000-0000-0000-0000',
            'titular' => $attributes['titular'] ?? 'José Martínez',
            'cedula' => 'V-12345678',
            'telefono' => '0414-0000000',
            'email' => 'conductor@example.com',
            'id_billetera' => null,
        ]);
    }

    public function test_registrar_pago_como_cliente_notifica_al_conductor_asignado(): void
    {
        $metodo = $this->metodoConductor('transferencia_ves', 'VES', true);

        Sanctum::actingAs($this->cliente, ['*']);

        $this->postJson(route('api.pedidos.pagos.store', $this->pedido), [
            'metodo_id' => $metodo->id,
            'referencia' => 'TRF-NOTIF-1',
        ])->assertCreated();

        $this->assertDatabaseCount('notifications', 1);

        $notification = $this->conductorUser->fresh()->notifications()->first();
        $this->assertNotNull($notification);
        $this->assertSame('pago_pedido_reportado', $notification->data['type'] ?? null);
        $this->assertSame($this->pedido->id, $notification->data['pedido_id'] ?? null);
        $this->assertSame($this->viaje->id, $notification->data['viaje_id'] ?? null);
        $this->assertSame('/viajes/[id]/pedidos/[pedidoId]/entrega', $notification->data['action']['route'] ?? null);
        $this->assertSame((string) $this->viaje->id, $notification->data['action']['params']['id'] ?? null);
        $this->assertSame((string) $this->pedido->id, $notification->data['action']['params']['pedidoId'] ?? null);
    }

    public function test_registrar_pago_como_conductor_no_genera_notificacion_al_conductor(): void
    {
        $metodo = $this->metodoConductor('efectivo_usd', 'USD', false);

        Sanctum::actingAs($this->conductorUser, ['*']);

        $this->postJson(route('api.pedidos.pagos.store', $this->pedido), [
            'metodo_id' => $metodo->id,
            'monto' => 10,
        ])->assertCreated();

        $this->assertDatabaseCount('notifications', 0);
    }
}
