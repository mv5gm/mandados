<?php

namespace Tests\Feature;

use App\Models\Conductor;
use App\Models\Pedido;
use App\Models\User;
use App\Models\Viaje;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class ViajeManagementTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Conductor $conductor;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(DatabaseSeeder::class);

        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->admin = User::query()->where('email', 'admin@example.com')->firstOrFail();
        $this->conductor = Conductor::query()->where('placa', 'V-12345')->firstOrFail();
    }

    public function test_guests_cannot_access_trips(): void
    {
        $this->get(route('viajes.index'))->assertRedirect(route('login'));
    }

    public function test_users_without_permission_cannot_access_trips(): void
    {
        $user = User::query()->where('email', 'demo@example.com')->firstOrFail();

        $this->actingAs($user)->get(route('viajes.index'))->assertForbidden();
    }

    public function test_admins_can_see_the_trips_list(): void
    {
        $this->actingAs($this->admin)
            ->get(route('viajes.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Viajes/Index')
                ->has('viajes.data')
                ->has('stats')
                ->has('conductores')
                ->has('pedidosDisponibles'));
    }

    public function test_admins_can_create_trips(): void
    {
        $this->actingAs($this->admin)
            ->post(route('viajes.store'), [
                'conductor_id' => $this->conductor->id,
                'tipo_servicio' => Pedido::SERVICE_TYPE_STANDARD,
                'estado' => Viaje::ESTADO_ASIGNADO,
                'fecha_agendada' => now()->addDay()->toDateString(),
                'hora_corte' => now()->addDay()->setTime(19, 0)->format('Y-m-d H:i:s'),
            ])
            ->assertRedirect(route('viajes.index'));

        $viaje = Viaje::query()->latest('id')->firstOrFail();

        $this->assertStringStartsWith('VJE-', $viaje->code);
        $this->assertSame($this->conductor->id, $viaje->conductor_id);
        $this->assertSame(Viaje::ESTADO_ASIGNADO, $viaje->estado);
        $this->assertNotNull($viaje->asignado_el);
    }

    public function test_admins_can_assign_multiple_orders_to_a_trip(): void
    {
        $pedidos = Pedido::query()
            ->whereIn('code', ['MND-000001', 'MND-000003'])
            ->get();

        $this->actingAs($this->admin)
            ->post(route('viajes.store'), [
                'conductor_id' => $this->conductor->id,
                'tipo_servicio' => Pedido::SERVICE_TYPE_STANDARD,
                'estado' => Viaje::ESTADO_ASIGNADO,
                'fecha_agendada' => now()->addDay()->toDateString(),
                'pedidos' => $pedidos->pluck('id')->all(),
            ])
            ->assertRedirect(route('viajes.index'));

        $viaje = Viaje::query()->latest('id')->firstOrFail();

        $this->assertSame(2, $viaje->pedidos()->count());

        foreach ($pedidos as $pedido) {
            $this->assertDatabaseHas('pedidos', [
                'id' => $pedido->id,
                'viaje_id' => $viaje->id,
            ]);
        }
    }

    public function test_selected_orders_cannot_exceed_the_vehicle_weight_capacity(): void
    {
        $this->conductor->update(['peso_maximo_kg' => 3]);

        $pedidos = Pedido::query()
            ->whereIn('code', ['MND-000001', 'MND-000002'])
            ->get();

        $this->actingAs($this->admin)
            ->post(route('viajes.store'), [
                'conductor_id' => $this->conductor->id,
                'tipo_servicio' => Pedido::SERVICE_TYPE_STANDARD,
                'estado' => Viaje::ESTADO_ASIGNADO,
                'fecha_agendada' => now()->addDay()->toDateString(),
                'pedidos' => $pedidos->pluck('id')->all(),
            ])
            ->assertSessionHasErrors('pedidos');

        $this->assertSame(1, Viaje::query()->count());
    }

    public function test_updating_a_trip_replaces_its_assigned_orders(): void
    {
        $viaje = Viaje::query()->where('code', 'VJE-STAN1')->firstOrFail();
        $nuevoPedido = Pedido::query()->where('code', 'MND-000001')->firstOrFail();
        $pedidoAnterior = Pedido::query()->where('code', 'MND-000002')->firstOrFail();

        $this->actingAs($this->admin)
            ->put(route('viajes.update', $viaje), [
                'code' => $viaje->code,
                'conductor_id' => $this->conductor->id,
                'tipo_servicio' => Pedido::SERVICE_TYPE_STANDARD,
                'estado' => Viaje::ESTADO_ASIGNADO,
                'fecha_agendada' => now()->addDay()->toDateString(),
                'pedidos' => [$nuevoPedido->id],
            ])
            ->assertRedirect(route('viajes.index'));

        $this->assertDatabaseHas('pedidos', [
            'id' => $nuevoPedido->id,
            'viaje_id' => $viaje->id,
        ]);
        $this->assertDatabaseHas('pedidos', [
            'id' => $pedidoAnterior->id,
            'viaje_id' => null,
        ]);
    }

    public function test_trips_require_a_conductor_and_valid_data(): void
    {
        $this->actingAs($this->admin)
            ->post(route('viajes.store'), [])
            ->assertSessionHasErrors([
                'conductor_id',
                'tipo_servicio',
                'estado',
                'fecha_agendada',
            ]);
    }

    public function test_admins_can_update_trips(): void
    {
        $viaje = Viaje::query()->where('code', 'VJE-STAN1')->firstOrFail();

        $this->actingAs($this->admin)
            ->put(route('viajes.update', $viaje), [
                'code' => $viaje->code,
                'conductor_id' => $this->conductor->id,
                'tipo_servicio' => Pedido::SERVICE_TYPE_EXPRESS,
                'estado' => Viaje::ESTADO_COMPLETADO,
                'fecha_agendada' => now()->toDateString(),
            ])
            ->assertRedirect(route('viajes.index'));

        $viaje->refresh();

        $this->assertSame(Pedido::SERVICE_TYPE_EXPRESS, $viaje->tipo_servicio);
        $this->assertSame(Viaje::ESTADO_COMPLETADO, $viaje->estado);
        $this->assertNotNull($viaje->completado_el);
    }

    public function test_deleting_a_trip_keeps_its_orders_unassigned(): void
    {
        $viaje = Viaje::query()->where('code', 'VJE-STAN1')->firstOrFail();
        $order = Pedido::query()->where('viaje_id', $viaje->id)->firstOrFail();

        $this->actingAs($this->admin)
            ->delete(route('viajes.destroy', $viaje))
            ->assertRedirect(route('viajes.index'));

        $this->assertSoftDeleted($viaje);
        $this->assertDatabaseHas('pedidos', [
            'id' => $order->id,
            'viaje_id' => null,
        ]);
    }

    public function test_admins_can_unlink_the_orders_from_a_trip(): void
    {
        $viaje = Viaje::query()->where('code', 'VJE-STAN1')->firstOrFail();
        $pedidos = $viaje->pedidos()->pluck('id');

        $this->assertNotEmpty($pedidos);

        $this->actingAs($this->admin)
            ->post(route('viajes.desvincular-pedidos', $viaje))
            ->assertRedirect(route('viajes.index'))
            ->assertSessionHas('success');

        $this->assertModelExists($viaje);
        $this->assertSame(0, $viaje->pedidos()->count());

        foreach ($pedidos as $pedidoId) {
            $this->assertDatabaseHas('pedidos', [
                'id' => $pedidoId,
                'viaje_id' => null,
            ]);
        }
    }

    public function test_users_without_trip_edit_permission_cannot_unlink_orders(): void
    {
        $viaje = Viaje::query()->where('code', 'VJE-STAN1')->firstOrFail();
        $user = User::query()->where('email', 'demo@example.com')->firstOrFail();

        $this->actingAs($user)
            ->post(route('viajes.desvincular-pedidos', $viaje))
            ->assertForbidden();

        $this->assertGreaterThan(0, $viaje->pedidos()->count());
    }

    public function test_admins_can_unlink_a_single_order_from_a_trip(): void
    {
        $viaje = Viaje::query()->where('code', 'VJE-STAN1')->firstOrFail();
        $pedidos = $viaje->pedidos()->pluck('id');
        $pedidoId = $pedidos->first();

        $this->assertNotNull($pedidoId);

        $this->actingAs($this->admin)
            ->post(route('viajes.desvincular-pedido', [$viaje, $pedidoId]))
            ->assertRedirect(route('viajes.index'))
            ->assertSessionHas('success');

        $this->assertDatabaseHas('pedidos', [
            'id' => $pedidoId,
            'viaje_id' => null,
        ]);
        $this->assertSame($pedidos->count() - 1, $viaje->pedidos()->count());
    }

    public function test_unlinking_an_order_from_another_trip_returns_not_found(): void
    {
        $viaje = Viaje::query()->where('code', 'VJE-STAN1')->firstOrFail();
        $otroPedido = Pedido::factory()->create(['viaje_id' => null]);

        $this->actingAs($this->admin)
            ->post(route('viajes.desvincular-pedido', [$viaje, $otroPedido]))
            ->assertNotFound();
    }

    public function test_admins_can_see_the_deleted_trips_trash(): void
    {
        $viaje = Viaje::query()->where('code', 'VJE-STAN1')->firstOrFail();
        $viaje->delete();

        $this->actingAs($this->admin)
            ->get(route('viajes.trash'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Viajes/Trash')
                ->has('viajes.data', 1)
                ->where('viajes.data.0.id', $viaje->id));
    }

    public function test_admins_can_restore_deleted_trips(): void
    {
        $viaje = Viaje::query()->where('code', 'VJE-STAN1')->firstOrFail();
        $viaje->delete();

        $this->actingAs($this->admin)
            ->post(route('viajes.restore', $viaje))
            ->assertRedirect(route('viajes.trash'))
            ->assertSessionHas('success');

        $this->assertNotSoftDeleted($viaje->fresh());
    }

    public function test_admins_can_permanently_delete_trips_and_keep_orders_unassigned(): void
    {
        $viaje = Viaje::query()->where('code', 'VJE-STAN1')->firstOrFail();
        $order = Pedido::query()->where('viaje_id', $viaje->id)->firstOrFail();
        $viaje->delete();

        $this->actingAs($this->admin)
            ->delete(route('viajes.force-destroy', $viaje))
            ->assertRedirect(route('viajes.trash'))
            ->assertSessionHas('success');

        $this->assertDatabaseMissing('viajes', ['id' => $viaje->id]);
        $this->assertDatabaseHas('pedidos', [
            'id' => $order->id,
            'viaje_id' => null,
        ]);
    }

    public function test_users_without_permission_cannot_restore_or_force_delete_trips(): void
    {
        $user = User::query()->where('email', 'demo@example.com')->firstOrFail();
        $viaje = Viaje::query()->where('code', 'VJE-STAN1')->firstOrFail();
        $viaje->delete();

        $this->actingAs($user)->post(route('viajes.restore', $viaje))->assertForbidden();
        $this->actingAs($user)->delete(route('viajes.force-destroy', $viaje))->assertForbidden();
    }
}
