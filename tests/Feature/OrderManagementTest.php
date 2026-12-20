<?php

namespace Tests\Feature;

use App\Models\Pedido;
use App\Models\User;
use App\Models\Viaje;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class OrderManagementTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $client;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(DatabaseSeeder::class);

        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->admin = User::query()->where('email', 'admin@example.com')->firstOrFail();
        $this->client = User::query()->where('email', 'cliente@example.com')->firstOrFail();
    }

    public function test_guests_cannot_access_orders(): void
    {
        $this->get(route('orders.index'))->assertRedirect(route('login'));
    }

    public function test_users_without_permission_cannot_access_orders(): void
    {
        $user = User::query()->where('email', 'demo@example.com')->firstOrFail();

        $this->actingAs($user)->get(route('orders.index'))->assertForbidden();
    }

    public function test_admins_can_see_the_orders_list(): void
    {
        $this->actingAs($this->admin)
            ->get(route('orders.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Pedidos/Index')
                ->has('orders.data')
                ->has('stats')
                ->has('clients')
                ->has('viajes'));
    }

    public function test_admins_can_see_the_orders_list_with_a_trailing_slash(): void
    {
        $this->actingAs($this->admin)
            ->get('/pedidos/')
            ->assertOk();
    }

    public function test_admins_can_create_orders(): void
    {
        $response = $this->actingAs($this->admin)
            ->post(route('orders.store'), $this->payload());

        $response->assertRedirect(route('orders.index'));

        $order = Pedido::query()->latest('id')->firstOrFail();

        $this->assertStringStartsWith('MND-', $order->code);
        $this->assertSame($this->client->id, $order->cliente_id);
        $this->assertSame(Pedido::STATUS_RECEIVED, $order->estado);
        $this->assertSame('150.00', $order->total_ves);
        $this->assertSame('2.63', $order->ganancia_conductor_usd);
        $this->assertSame('0.88', $order->ganancia_plataforma_usd);
    }

    public function test_orders_can_be_grouped_in_a_trip(): void
    {
        $viaje = Viaje::query()->where('code', 'VJE-STAN1')->firstOrFail();

        $this->actingAs($this->admin)
            ->post(route('orders.store'), [
                ...$this->payload(),
                'viaje_id' => $viaje->id,
            ])
            ->assertRedirect(route('orders.index'));

        $order = Pedido::query()->latest('id')->firstOrFail();

        $this->assertSame($viaje->id, $order->viaje_id);
    }

    public function test_orders_require_valid_data(): void
    {
        $this->actingAs($this->admin)
            ->post(route('orders.store'), [])
            ->assertSessionHasErrors([
                'cliente_id',
                'tipo_servicio',
                'estado',
                'tracking_mrw',
                'rango_peso',
                'tipo_paquete',
                'tipo_seguro',
                'sector_entrega',
                'tarifa_base_usd',
                'total_usd',
                'estado_pago',
            ]);
    }

    public function test_admins_can_update_orders(): void
    {
        $order = Pedido::query()->where('code', 'MND-000001')->firstOrFail();

        $this->actingAs($this->admin)
            ->put(route('orders.update', $order), [
                ...$this->payload(),
                'code' => $order->code,
                'estado' => Pedido::STATUS_DELIVERED,
                'total_usd' => 5,
            ])
            ->assertRedirect(route('orders.index'));

        $order->refresh();

        $this->assertSame(Pedido::STATUS_DELIVERED, $order->estado);
        $this->assertNotNull($order->entregado_el);
        $this->assertSame('5.00', $order->total_usd);
    }

    public function test_admins_can_delete_orders(): void
    {
        $order = Pedido::query()->where('code', 'MND-000001')->firstOrFail();

        $this->actingAs($this->admin)
            ->delete(route('orders.destroy', $order))
            ->assertRedirect(route('orders.index'));

        $this->assertSoftDeleted($order);
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(): array
    {
        return [
            'cliente_id' => $this->client->id,
            'tipo_servicio' => Pedido::SERVICE_TYPE_STANDARD,
            'estado' => Pedido::STATUS_RECEIVED,
            'tracking_mrw' => 'TRK-TEST-0001',
            'remitente' => 'Tienda de prueba',
            'rango_peso' => Pedido::WEIGHT_UNDER_2,
            'tipo_paquete' => Pedido::PACKAGE_ENVELOPE,
            'tipo_seguro' => Pedido::INSURANCE_BASIC,
            'sector_entrega' => 'Sector 1, Carúpano',
            'calle_entrega' => 'Calle Prueba',
            'fecha_recogida_agendada' => now()->addDay()->toDateString(),
            'pin_entrega' => '1234',
            'tarifa_base_usd' => 3.50,
            'total_usd' => 3.50,
            'tasa_cambio' => 42.8571,
            'metodo_pago' => Pedido::PAYMENT_CASH_USD,
            'estado_pago' => Pedido::PAYMENT_PENDING,
        ];
    }

    public function test_orders_page_only_lists_users_with_the_client_role(): void
    {
        $this->actingAs($this->admin)
            ->get(route('orders.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Pedidos/Index')
                ->where('clients', function ($clients): bool {
                    $ids = collect($clients)->pluck('id')->all();

                    return $ids === [$this->client->id];
                }));
    }

    public function test_admins_can_see_the_deleted_orders_trash(): void
    {
        $order = Pedido::query()->where('code', 'MND-000001')->firstOrFail();
        $order->delete();

        $this->actingAs($this->admin)
            ->get(route('orders.trash'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Pedidos/Trash')
                ->has('orders.data', 1)
                ->where('orders.data.0.id', $order->id));
    }

    public function test_admins_can_restore_deleted_orders(): void
    {
        $order = Pedido::query()->where('code', 'MND-000001')->firstOrFail();
        $order->delete();

        $this->actingAs($this->admin)
            ->post(route('orders.restore', $order))
            ->assertRedirect(route('orders.trash'))
            ->assertSessionHas('success');

        $this->assertNotSoftDeleted($order->fresh());
    }

    public function test_admins_can_permanently_delete_orders(): void
    {
        $order = Pedido::query()->where('code', 'MND-000001')->firstOrFail();
        $order->delete();

        $this->actingAs($this->admin)
            ->delete(route('orders.force-destroy', $order))
            ->assertRedirect(route('orders.trash'))
            ->assertSessionHas('success');

        $this->assertDatabaseMissing('pedidos', ['id' => $order->id]);
    }

    public function test_users_without_permission_cannot_restore_or_force_delete_orders(): void
    {
        $user = User::query()->where('email', 'demo@example.com')->firstOrFail();
        $order = Pedido::query()->where('code', 'MND-000001')->firstOrFail();
        $order->delete();

        $this->actingAs($user)->post(route('orders.restore', $order))->assertForbidden();
        $this->actingAs($user)->delete(route('orders.force-destroy', $order))->assertForbidden();
    }
}
