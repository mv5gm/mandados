<?php

namespace Tests\Feature;

use App\Models\Pago;
use App\Models\Pedido;
use App\Models\TasaCambio;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class IngresoManagementTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);
    }

    public function test_guest_is_redirected_to_login(): void
    {
        $this->get(route('ingresos.index'))
            ->assertRedirect(route('login'));
    }

    public function test_non_admin_user_cannot_manage_incomes(): void
    {
        $client = $this->createClient();
        $pago = Pago::factory()->create();

        $payload = [
            'pedido_id' => $pago->pedido_id,
            'metodo' => 'efectivo_usd',
            'monto' => '10.00',
            'estado' => Pago::ESTADO_ENVIADO,
        ];

        $this->actingAs($client)
            ->get(route('ingresos.index'))
            ->assertForbidden();

        $this->actingAs($client)
            ->post(route('ingresos.store'), $payload)
            ->assertForbidden();

        $this->actingAs($client)
            ->put(route('ingresos.update', $pago), $payload)
            ->assertForbidden();

        $this->actingAs($client)
            ->delete(route('ingresos.destroy', $pago))
            ->assertForbidden();

        $this->assertModelExists($pago);
    }

    public function test_admin_can_list_incomes(): void
    {
        $admin = $this->createAdmin();
        Pago::factory()->create([
            'monto_usd' => 12.5,
            'estado' => Pago::ESTADO_ENVIADO,
        ]);

        $this->actingAs($admin)
            ->get(route('ingresos.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Ingresos/Index')
                ->has('ingresos.data', 1)
                ->has('metodos')
                ->has('estados')
                ->has('pedidos')
                ->where('ingresos.data.0.monto_usd', 12.5)
                ->where('stats.total_usd', 12.5)
                ->where('stats.cantidad', 1)
                ->where('stats.pendientes', 1));
    }

    public function test_admin_can_register_a_usd_income(): void
    {
        $admin = $this->createAdmin();
        $pedido = Pedido::factory()->create(['total_usd' => 10]);

        $this->actingAs($admin)
            ->post(route('ingresos.store'), [
                'pedido_id' => $pedido->id,
                'metodo' => 'efectivo_usd',
                'monto' => '10.00',
                'estado' => Pago::ESTADO_VERIFICADO,
            ])
            ->assertRedirect(route('ingresos.index'))
            ->assertSessionHas('success', 'Ingreso registrado correctamente.');

        $this->assertDatabaseHas('pagos', [
            'pedido_id' => $pedido->id,
            'cliente_id' => $pedido->cliente_id,
            'metodo' => 'efectivo_usd',
            'moneda' => 'USD',
            'monto' => 10,
            'tasa' => 1,
            'monto_usd' => 10,
            'estado' => Pago::ESTADO_VERIFICADO,
            'verificado_por' => $admin->id,
        ]);

        $this->assertSame(Pedido::PAYMENT_VERIFIED, $pedido->fresh()->estado_pago);
    }

    public function test_admin_can_register_a_ves_income_with_an_explicit_rate(): void
    {
        $admin = $this->createAdmin();
        $pedido = Pedido::factory()->create(['total_usd' => 10]);

        $this->actingAs($admin)
            ->post(route('ingresos.store'), [
                'pedido_id' => $pedido->id,
                'metodo' => 'transferencia_ves',
                'monto' => '400.00',
                'tasa' => '40.0000',
                'referencia' => 'OP-123456',
                'estado' => Pago::ESTADO_ENVIADO,
            ])
            ->assertRedirect(route('ingresos.index'));

        $this->assertDatabaseHas('pagos', [
            'pedido_id' => $pedido->id,
            'metodo' => 'transferencia_ves',
            'moneda' => 'VES',
            'tasa' => 40,
            'monto_usd' => 10,
        ]);
    }

    public function test_ves_income_uses_the_active_rate_when_none_is_sent(): void
    {
        $admin = $this->createAdmin();
        TasaCambio::factory()->create([
            'moneda' => 'USD',
            'tasa' => 50,
            'activo' => true,
        ]);
        $pedido = Pedido::factory()->create(['total_usd' => 8]);

        $this->actingAs($admin)
            ->post(route('ingresos.store'), [
                'pedido_id' => $pedido->id,
                'metodo' => 'transferencia_ves',
                'monto' => '400.00',
                'referencia' => 'OP-999999',
                'estado' => Pago::ESTADO_ENVIADO,
            ])
            ->assertRedirect(route('ingresos.index'));

        $this->assertDatabaseHas('pagos', [
            'pedido_id' => $pedido->id,
            'tasa' => 50,
            'monto_usd' => 8,
        ]);
    }

    public function test_ves_transfer_requires_a_reference(): void
    {
        $admin = $this->createAdmin();
        $pedido = Pedido::factory()->create();

        $this->actingAs($admin)
            ->post(route('ingresos.store'), [
                'pedido_id' => $pedido->id,
                'metodo' => 'transferencia_ves',
                'monto' => '100.00',
                'estado' => Pago::ESTADO_ENVIADO,
            ])
            ->assertSessionHasErrors('referencia');

        $this->assertDatabaseCount('pagos', 0);
    }

    public function test_income_requires_valid_data(): void
    {
        $admin = $this->createAdmin();

        $this->actingAs($admin)
            ->post(route('ingresos.store'), [])
            ->assertSessionHasErrors(['pedido_id', 'metodo', 'monto', 'estado']);

        $this->assertDatabaseCount('pagos', 0);
    }

    public function test_admin_can_update_an_income(): void
    {
        $admin = $this->createAdmin();
        $pago = Pago::factory()->create([
            'metodo' => 'efectivo_usd',
            'moneda' => 'USD',
            'monto' => 5,
            'tasa' => 1,
            'monto_usd' => 5,
            'estado' => Pago::ESTADO_ENVIADO,
        ]);

        $this->actingAs($admin)
            ->put(route('ingresos.update', $pago), [
                'pedido_id' => $pago->pedido_id,
                'metodo' => 'efectivo_usd',
                'monto' => '7.50',
                'estado' => Pago::ESTADO_RECHAZADO,
            ])
            ->assertRedirect(route('ingresos.index'))
            ->assertSessionHas('success', 'Ingreso actualizado correctamente.');

        $this->assertDatabaseHas('pagos', [
            'id' => $pago->id,
            'monto' => 7.5,
            'monto_usd' => 7.5,
            'estado' => Pago::ESTADO_RECHAZADO,
            'verificado_por' => null,
        ]);
    }

    public function test_deleting_an_income_recalculates_the_order_payment_status(): void
    {
        $admin = $this->createAdmin();
        $pedido = Pedido::factory()->create([
            'total_usd' => 10,
            'estado_pago' => Pedido::PAYMENT_VERIFIED,
        ]);
        $pago = Pago::factory()->create([
            'pedido_id' => $pedido->id,
            'cliente_id' => $pedido->cliente_id,
            'metodo' => 'efectivo_usd',
            'moneda' => 'USD',
            'monto' => 10,
            'tasa' => 1,
            'monto_usd' => 10,
            'estado' => Pago::ESTADO_VERIFICADO,
        ]);

        $this->actingAs($admin)
            ->delete(route('ingresos.destroy', $pago))
            ->assertRedirect(route('ingresos.index'))
            ->assertSessionHas('success', 'Ingreso eliminado correctamente.');

        $this->assertModelMissing($pago);
        $this->assertSame(Pedido::PAYMENT_PENDING, $pedido->fresh()->estado_pago);
    }

    private function createAdmin(): User
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');

        return $admin;
    }

    private function createClient(): User
    {
        $client = User::factory()->create();
        $client->assignRole('cliente');

        return $client;
    }
}
