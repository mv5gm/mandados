<?php

namespace Tests\Feature;

use App\Models\Conductor;
use App\Models\HistorialEstadoPedido;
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

class EntregaPedidoApiTest extends TestCase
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

    public function test_el_conductor_puede_marcar_entregado_y_registrar_varios_pagos(): void
    {
        Sanctum::actingAs($this->conductorUser, ['*']);

        $response = $this->postJson(
            route('api.viajes.entrega.store', [$this->viaje, $this->pedido]),
            [
                'marcar_entregado' => true,
                'pagos' => [
                    [
                        'metodo' => Pedido::PAYMENT_CASH_USD,
                        'monto' => 4,
                    ],
                    [
                        'metodo' => Pedido::PAYMENT_TRANSFER_VES,
                        'monto' => 246,
                        'referencia' => 'TRF-123456',
                        'banco' => 'Banco de Venezuela',
                        'telefono_pagante' => '0414-1112233',
                    ],
                ],
            ],
        );

        $response->assertOk()
            ->assertJsonPath('pedido.estado', Pedido::STATUS_DELIVERED)
            ->assertJsonPath('pedido.estado_pago', Pedido::PAYMENT_SUBMITTED)
            ->assertJsonPath('pedido.total_pagado_usd', '10.00')
            ->assertJsonPath('pedido.saldo_usd', '0.00');

        $this->assertDatabaseHas('pedidos', [
            'id' => $this->pedido->id,
            'estado' => Pedido::STATUS_DELIVERED,
            'estado_pago' => Pedido::PAYMENT_SUBMITTED,
        ]);
        $this->assertNotNull($this->pedido->fresh()->entregado_el);

        $this->assertSame(2, Pago::query()->where('pedido_id', $this->pedido->id)->count());
        $this->assertDatabaseHas('pagos', [
            'pedido_id' => $this->pedido->id,
            'metodo' => Pedido::PAYMENT_CASH_USD,
            'moneda' => 'USD',
            'monto' => '4.00',
            'tasa' => '1.0000',
            'monto_usd' => '4.00',
            'estado' => Pago::ESTADO_ENVIADO,
        ]);
        $this->assertDatabaseHas('pagos', [
            'pedido_id' => $this->pedido->id,
            'metodo' => Pedido::PAYMENT_TRANSFER_VES,
            'moneda' => 'VES',
            'monto' => '246.00',
            'tasa' => '41.0000',
            'monto_usd' => '6.00',
            'referencia' => 'TRF-123456',
            'estado' => Pago::ESTADO_ENVIADO,
        ]);

        $this->assertSame(
            1,
            HistorialEstadoPedido::query()->where('pedido_id', $this->pedido->id)->count(),
        );
    }

    public function test_las_opciones_muestran_las_cuentas_de_la_empresa(): void
    {
        Sanctum::actingAs($this->conductorUser, ['*']);

        $response = $this->getJson(route('api.viajes.entrega.options', $this->viaje));

        $response->assertOk();

        $metodos = collect($response->json('metodos'))->keyBy('value');

        $this->assertTrue($metodos->has(Pedido::PAYMENT_TRANSFER_VES));
        $this->assertTrue($metodos->has(Pedido::PAYMENT_ZINLI));
        $this->assertTrue($metodos->has(Pedido::PAYMENT_ZELLE));
        $this->assertSame('USD', $metodos->get(Pedido::PAYMENT_ZELLE)['moneda']);
        $this->assertSame(
            'pagos@mandadosparia.com',
            $metodos->get(Pedido::PAYMENT_ZELLE)['datos'][1]['value'],
        );
        $this->assertNotNull($response->json('tasa_cambio'));
    }

    public function test_el_endpoint_rechaza_un_viaje_que_no_esta_abierto(): void
    {
        $this->viaje->update(['estado' => Viaje::ESTADO_ASIGNADO]);
        Sanctum::actingAs($this->conductorUser, ['*']);

        $this->postJson(
            route('api.viajes.entrega.store', [$this->viaje, $this->pedido]),
            [
                'marcar_entregado' => true,
                'pagos' => [
                    ['metodo' => Pedido::PAYMENT_CASH_USD, 'monto' => 10],
                ],
            ],
        )
            ->assertStatus(422)
            ->assertJsonValidationErrors('viaje');

        $this->assertSame(0, Pago::query()->where('pedido_id', $this->pedido->id)->count());
    }

    public function test_la_suma_de_los_pagos_debe_cubrir_el_saldo(): void
    {
        Sanctum::actingAs($this->conductorUser, ['*']);

        $this->postJson(
            route('api.viajes.entrega.store', [$this->viaje, $this->pedido]),
            [
                'marcar_entregado' => true,
                'pagos' => [
                    ['metodo' => Pedido::PAYMENT_CASH_USD, 'monto' => 4],
                ],
            ],
        )
            ->assertStatus(422)
            ->assertJsonValidationErrors('pagos');

        $this->assertSame(0, Pago::query()->where('pedido_id', $this->pedido->id)->count());
        $this->assertDatabaseHas('pedidos', [
            'id' => $this->pedido->id,
            'estado' => Pedido::STATUS_ASSIGNED,
        ]);
    }

    public function test_un_conductor_no_puede_registrar_un_pedido_de_otro_viaje(): void
    {
        $otroViaje = Viaje::factory()->create([
            'conductor_id' => $this->conductor->id,
            'estado' => Viaje::ESTADO_ABIERTO,
        ]);
        $otroPedido = Pedido::factory()->create([
            'cliente_id' => $this->cliente->id,
            'viaje_id' => $otroViaje->id,
            'total_usd' => 10,
        ]);
        Sanctum::actingAs($this->conductorUser, ['*']);

        $this->postJson(
            route('api.viajes.entrega.store', [$this->viaje, $otroPedido]),
            [
                'marcar_entregado' => true,
                'pagos' => [
                    ['metodo' => Pedido::PAYMENT_CASH_USD, 'monto' => 10],
                ],
            ],
        )->assertNotFound();
    }

    public function test_otro_conductor_no_puede_registrar_la_entrega(): void
    {
        $otroUsuario = User::factory()->create();
        $otroUsuario->syncRoles([Role::findByName('conductor', 'web')]);
        Conductor::factory()->aprobado()->create(['usuario_id' => $otroUsuario->id]);
        Sanctum::actingAs($otroUsuario, ['*']);

        $this->postJson(
            route('api.viajes.entrega.store', [$this->viaje, $this->pedido]),
            [
                'marcar_entregado' => true,
                'pagos' => [
                    ['metodo' => Pedido::PAYMENT_CASH_USD, 'monto' => 10],
                ],
            ],
        )->assertForbidden();
    }

    public function test_un_cliente_no_puede_usar_el_endpoint_de_entregas(): void
    {
        Sanctum::actingAs($this->cliente, ['*']);

        $this->postJson(
            route('api.viajes.entrega.store', [$this->viaje, $this->pedido]),
            [
                'marcar_entregado' => true,
                'pagos' => [
                    ['metodo' => Pedido::PAYMENT_CASH_USD, 'monto' => 10],
                ],
            ],
        )->assertForbidden();
    }

    public function test_el_viaje_abierto_expone_la_accion_para_el_conductor_asignado(): void
    {
        Sanctum::actingAs($this->conductorUser, ['*']);

        $this->getJson(route('api.viajes.show', $this->viaje))
            ->assertOk()
            ->assertJsonPath('viaje.puede_registrar_entrega', true)
            ->assertJsonPath('viaje.pedidos.0.puede_entregar', true)
            ->assertJsonPath('viaje.pedidos.0.saldo_usd', '10.00');
    }
}
