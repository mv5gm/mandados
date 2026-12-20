<?php

namespace Tests\Feature;

use App\Models\Conductor;
use App\Models\HistorialEstadoPedido;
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

    public function test_el_conductor_puede_marcar_un_pedido_como_entregado_sin_registrar_pagos(): void
    {
        Sanctum::actingAs($this->conductorUser, ['*']);

        $this->postJson(route('api.viajes.entrega.store', [$this->viaje, $this->pedido]))
            ->assertOk()
            ->assertJsonPath('message', 'Entrega registrada correctamente.')
            ->assertJsonPath('pedido.estado', Pedido::STATUS_DELIVERED)
            ->assertJsonPath('pedido.estado_pago', Pedido::PAYMENT_PENDING)
            ->assertJsonPath('pedido.total_pagado_usd', '0.00')
            ->assertJsonPath('pedido.saldo_usd', '10.00');

        $this->assertDatabaseHas('pedidos', [
            'id' => $this->pedido->id,
            'estado' => Pedido::STATUS_DELIVERED,
            'estado_pago' => Pedido::PAYMENT_PENDING,
        ]);
        $this->assertNotNull($this->pedido->fresh()->entregado_el);
        $this->assertSame(0, Pago::query()->where('pedido_id', $this->pedido->id)->count());
        $this->assertSame(
            1,
            HistorialEstadoPedido::query()->where('pedido_id', $this->pedido->id)->count(),
        );
    }

    public function test_registrar_la_entrega_no_modifica_el_pago_reportado_por_el_cliente(): void
    {
        $pago = Pago::factory()->create([
            'pedido_id' => $this->pedido->id,
            'cliente_id' => $this->cliente->id,
            'metodo' => Pedido::PAYMENT_TRANSFER_VES,
            'moneda' => 'VES',
            'monto' => 410,
            'tasa' => 41,
            'monto_usd' => 10,
            'referencia' => 'TRF-CLIENTE-01',
            'estado' => Pago::ESTADO_ENVIADO,
            'verificado_por' => null,
            'verificado_el' => null,
        ]);
        $this->pedido->update(['estado_pago' => Pedido::PAYMENT_SUBMITTED]);

        Sanctum::actingAs($this->conductorUser, ['*']);

        $this->postJson(route('api.viajes.entrega.store', [$this->viaje, $this->pedido]))
            ->assertOk()
            ->assertJsonPath('pedido.estado', Pedido::STATUS_DELIVERED)
            ->assertJsonPath('pedido.estado_pago', Pedido::PAYMENT_SUBMITTED)
            ->assertJsonPath('pedido.saldo_usd', '0.00');

        // El pago conserva su estado: se confirma o rechaza desde el registro
        // de pagos del pedido, no desde la entrega.
        $this->assertDatabaseHas('pagos', [
            'id' => $pago->id,
            'estado' => Pago::ESTADO_ENVIADO,
            'verificado_por' => null,
            'referencia' => 'TRF-CLIENTE-01',
        ]);
        $this->assertDatabaseHas('pedidos', [
            'id' => $this->pedido->id,
            'estado_pago' => Pedido::PAYMENT_SUBMITTED,
        ]);
    }

    public function test_las_opciones_muestran_los_metodos_de_pago_del_conductor_asignado(): void
    {
        $propio = MetodoPago::factory()->create([
            'conductor_id' => $this->conductor->id,
            'nombre' => 'Pago móvil Banesco',
            'tipo' => MetodoPago::TIPO_PAGO_MOVIL,
            'moneda' => 'VES',
            'referencia_requerida' => true,
            'banco' => 'Banesco',
            'predeterminado' => true,
            'activo' => true,
        ]);

        MetodoPago::factory()->create([
            'conductor_id' => $this->conductor->id,
            'nombre' => 'Método inactivo',
            'activo' => false,
        ]);
        MetodoPago::factory()->create([
            'nombre' => 'Método de otro conductor',
            'activo' => true,
        ]);

        Sanctum::actingAs($this->conductorUser, ['*']);

        $response = $this->getJson(route('api.viajes.entrega.options', $this->viaje));

        $response->assertOk();
        $metodos = collect($response->json('metodos'));

        $this->assertCount(1, $metodos);
        $this->assertSame((string) $propio->id, $metodos[0]['value']);
        $this->assertSame('Pago móvil Banesco', $metodos[0]['label']);
        $this->assertSame(MetodoPago::TIPO_PAGO_MOVIL, $metodos[0]['tipo']);
        $this->assertSame('VES', $metodos[0]['moneda']);
        $this->assertTrue($metodos[0]['referencia_requerida']);
        $this->assertSame(
            'Banesco',
            collect($metodos[0]['datos'])->firstWhere('label', 'Banco receptor')['value'],
        );
        $this->assertNotNull($response->json('tasa_cambio'));
    }

    public function test_el_endpoint_rechaza_un_viaje_que_no_esta_abierto(): void
    {
        $this->viaje->update(['estado' => Viaje::ESTADO_ASIGNADO]);
        Sanctum::actingAs($this->conductorUser, ['*']);

        $this->postJson(route('api.viajes.entrega.store', [$this->viaje, $this->pedido]))
            ->assertStatus(422)
            ->assertJsonValidationErrors('viaje');

        $this->assertDatabaseHas('pedidos', [
            'id' => $this->pedido->id,
            'estado' => Pedido::STATUS_ASSIGNED,
        ]);
    }

    public function test_no_se_puede_registrar_dos_veces_la_entrega(): void
    {
        $this->pedido->update([
            'estado' => Pedido::STATUS_DELIVERED,
            'entregado_el' => now(),
        ]);

        Sanctum::actingAs($this->conductorUser, ['*']);

        $this->postJson(route('api.viajes.entrega.store', [$this->viaje, $this->pedido]))
            ->assertStatus(422)
            ->assertJsonValidationErrors('pedido');
    }

    public function test_no_se_puede_entregar_un_pedido_cancelado(): void
    {
        $this->pedido->update(['estado' => Pedido::STATUS_CANCELLED]);

        Sanctum::actingAs($this->conductorUser, ['*']);

        $this->postJson(route('api.viajes.entrega.store', [$this->viaje, $this->pedido]))
            ->assertStatus(422)
            ->assertJsonValidationErrors('pedido');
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
        )->assertForbidden();
    }

    public function test_un_cliente_no_puede_usar_el_endpoint_de_entregas(): void
    {
        Sanctum::actingAs($this->cliente, ['*']);

        $this->postJson(
            route('api.viajes.entrega.store', [$this->viaje, $this->pedido]),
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

    public function test_un_pedido_entregado_con_pago_pendiente_de_verificacion_sigue_exponiendo_la_accion(): void
    {
        $this->pedido->update([
            'estado' => Pedido::STATUS_DELIVERED,
            'estado_pago' => Pedido::PAYMENT_SUBMITTED,
            'entregado_el' => now(),
        ]);

        Pago::factory()->create([
            'pedido_id' => $this->pedido->id,
            'cliente_id' => $this->cliente->id,
            'metodo' => Pedido::PAYMENT_TRANSFER_VES,
            'moneda' => 'VES',
            'monto' => 410,
            'tasa' => 41,
            'monto_usd' => 10,
            'referencia' => 'TRF-CLIENTE-01',
            'estado' => Pago::ESTADO_ENVIADO,
        ]);

        Sanctum::actingAs($this->conductorUser, ['*']);

        $this->getJson(route('api.viajes.show', $this->viaje))
            ->assertOk()
            ->assertJsonPath('viaje.pedidos.0.puede_entregar', true);
    }

    public function test_un_pedido_entregado_y_pagado_verificado_ya_no_expone_la_accion_de_entrega(): void
    {
        $this->pedido->update([
            'estado' => Pedido::STATUS_DELIVERED,
            'estado_pago' => Pedido::PAYMENT_VERIFIED,
            'entregado_el' => now(),
        ]);

        Pago::factory()->create([
            'pedido_id' => $this->pedido->id,
            'cliente_id' => $this->cliente->id,
            'metodo' => Pedido::PAYMENT_TRANSFER_VES,
            'moneda' => 'VES',
            'monto' => 410,
            'tasa' => 41,
            'monto_usd' => 10,
            'referencia' => 'TRF-OK-01',
            'estado' => Pago::ESTADO_VERIFICADO,
            'verificado_por' => $this->conductorUser->id,
            'verificado_el' => now(),
        ]);

        Sanctum::actingAs($this->conductorUser, ['*']);

        $this->getJson(route('api.viajes.show', $this->viaje))
            ->assertOk()
            ->assertJsonPath('viaje.pedidos.0.puede_entregar', false);
    }
}
