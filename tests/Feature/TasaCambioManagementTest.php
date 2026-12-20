<?php

namespace Tests\Feature;

use App\Models\TasaCambio;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class TasaCambioManagementTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);
    }

    public function test_guest_is_redirected_to_login(): void
    {
        $this->get(route('tasas-cambio.index'))
            ->assertRedirect(route('login'));
    }

    public function test_non_admin_user_cannot_list_exchange_rates(): void
    {
        $user = $this->createClient();

        $this->actingAs($user)
            ->get(route('tasas-cambio.index'))
            ->assertForbidden();
    }

    public function test_non_admin_user_cannot_create_exchange_rate(): void
    {
        $user = $this->createClient();

        $this->actingAs($user)
            ->post(route('tasas-cambio.store'), [
                'moneda' => 'USD',
                'tasa' => '42.5000',
                'origen' => TasaCambio::ORIGEN_MANUAL,
                'fecha_efectiva' => '2026-11-29',
                'activo' => true,
            ])
            ->assertForbidden();

        $this->assertDatabaseCount('tasas_cambio', 0);
    }

    public function test_non_admin_user_cannot_update_exchange_rate(): void
    {
        $user = $this->createClient();
        $tasa = TasaCambio::factory()->create(['moneda' => 'USD']);

        $this->actingAs($user)
            ->put(route('tasas-cambio.update', $tasa), [
                'moneda' => 'EUR',
                'tasa' => '45.1234',
                'origen' => TasaCambio::ORIGEN_MANUAL,
                'fecha_efectiva' => '2026-11-30',
                'activo' => true,
            ])
            ->assertForbidden();

        $this->assertDatabaseHas('tasas_cambio', [
            'id' => $tasa->id,
            'moneda' => 'USD',
        ]);
    }

    public function test_non_admin_user_cannot_delete_exchange_rate(): void
    {
        $user = $this->createClient();
        $tasa = TasaCambio::factory()->create();

        $this->actingAs($user)
            ->delete(route('tasas-cambio.destroy', $tasa))
            ->assertForbidden();

        $this->assertModelExists($tasa);
    }

    public function test_user_with_permission_can_list_exchange_rates(): void
    {
        $user = User::factory()->create();
        $user->givePermissionTo('tasas_cambio.ver');

        TasaCambio::factory()->create(['moneda' => 'USD']);

        $this->actingAs($user)
            ->get(route('tasas-cambio.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('TasasCambio/Index')
                ->has('tasas.data', 1));
    }

    public function test_admin_can_list_exchange_rates(): void
    {
        $admin = $this->createAdmin();
        TasaCambio::factory()->create([
            'moneda' => 'USD',
            'tasa' => 41.25,
            'activo' => true,
        ]);

        $this->actingAs($admin)
            ->get(route('tasas-cambio.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('TasasCambio/Index')
                ->has('tasas.data', 1)
                ->where('tasas.data.0.moneda', 'USD')
                ->where('stats.total', 1)
                ->where('stats.activas', 1));
    }

    public function test_admin_can_filter_exchange_rates(): void
    {
        $admin = $this->createAdmin();
        TasaCambio::factory()->create([
            'moneda' => 'USD',
            'tasa' => 41.25,
            'activo' => true,
        ]);
        TasaCambio::factory()->inactiva()->create([
            'moneda' => 'EUR',
            'tasa' => 45.50,
        ]);

        $this->actingAs($admin)
            ->get(route('tasas-cambio.index', [
                'search' => 'USD',
                'activo' => 'activo',
            ]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('TasasCambio/Index')
                ->has('tasas.data', 1)
                ->where('tasas.data.0.moneda', 'USD')
                ->where('filters.search', 'USD')
                ->where('filters.activo', 'activo')
                ->where('stats.total', 2)
                ->where('stats.activas', 1)
                ->where('stats.inactivas', 1));
    }

    public function test_admin_can_create_exchange_rate(): void
    {
        $admin = $this->createAdmin();

        $this->actingAs($admin)
            ->post(route('tasas-cambio.store'), [
                'moneda' => 'usd',
                'tasa' => '42.5000',
                'origen' => TasaCambio::ORIGEN_MANUAL,
                'fecha_efectiva' => '2026-11-29',
                'activo' => true,
            ])
            ->assertRedirect(route('tasas-cambio.index'))
            ->assertSessionHas('success', 'Tasa de cambio creada correctamente.');

        $this->assertDatabaseHas('tasas_cambio', [
            'moneda' => 'USD',
            'tasa' => 42.5000,
            'origen' => TasaCambio::ORIGEN_MANUAL,
            'fecha_efectiva' => '2026-11-29 00:00:00',
            'activo' => true,
            'creado_por' => $admin->id,
        ]);
    }

    public function test_admin_can_update_exchange_rate(): void
    {
        $admin = $this->createAdmin();
        $tasa = TasaCambio::factory()->create(['moneda' => 'USD']);

        $this->actingAs($admin)
            ->put(route('tasas-cambio.update', $tasa), [
                'moneda' => 'eur',
                'tasa' => '45.1234',
                'origen' => TasaCambio::ORIGEN_MANUAL,
                'fecha_efectiva' => '2026-11-30',
                'activo' => false,
            ])
            ->assertRedirect(route('tasas-cambio.index'))
            ->assertSessionHas('success', 'Tasa de cambio actualizada correctamente.');

        $this->assertDatabaseHas('tasas_cambio', [
            'id' => $tasa->id,
            'moneda' => 'EUR',
            'tasa' => 45.12,
            'activo' => false,
        ]);
    }

    public function test_admin_can_delete_exchange_rate(): void
    {
        $admin = $this->createAdmin();
        $tasa = TasaCambio::factory()->create();

        $this->actingAs($admin)
            ->delete(route('tasas-cambio.destroy', $tasa))
            ->assertRedirect(route('tasas-cambio.index'))
            ->assertSessionHas('success', 'Tasa de cambio eliminada correctamente.');

        $this->assertModelMissing($tasa);
    }

    public function test_exchange_rate_validation_requires_valid_data(): void
    {
        $admin = $this->createAdmin();

        $this->actingAs($admin)
            ->post(route('tasas-cambio.store'), [
                'moneda' => 'US',
                'tasa' => '0',
                'origen' => 'invalido',
                'fecha_efectiva' => '',
            ])
            ->assertSessionHasErrors(['moneda', 'tasa', 'origen', 'fecha_efectiva']);

        $this->assertDatabaseCount('tasas_cambio', 0);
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
