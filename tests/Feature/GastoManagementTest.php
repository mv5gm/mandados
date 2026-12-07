<?php

namespace Tests\Feature;

use App\Models\Gasto;
use App\Models\TasaCambio;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class GastoManagementTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);
    }

    public function test_guest_is_redirected_to_login(): void
    {
        $this->get(route('gastos.index'))
            ->assertRedirect(route('login'));
    }

    public function test_non_admin_user_cannot_manage_expenses(): void
    {
        $client = $this->createClient();
        $gasto = Gasto::factory()->create();

        $payload = $this->payload();

        $this->actingAs($client)
            ->get(route('gastos.index'))
            ->assertForbidden();

        $this->actingAs($client)
            ->post(route('gastos.store'), $payload)
            ->assertForbidden();

        $this->actingAs($client)
            ->put(route('gastos.update', $gasto), $payload)
            ->assertForbidden();

        $this->actingAs($client)
            ->delete(route('gastos.destroy', $gasto))
            ->assertForbidden();

        $this->assertModelExists($gasto);
    }

    public function test_admin_can_list_expenses(): void
    {
        $admin = $this->createAdmin();
        Gasto::factory()->create([
            'concepto' => 'Compra de combustible',
            'categoria' => Gasto::CATEGORIA_COMBUSTIBLE,
            'moneda' => 'USD',
            'tasa' => 1,
            'monto' => 20,
            'monto_usd' => 20,
            'fecha' => today(),
        ]);

        $this->actingAs($admin)
            ->get(route('gastos.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Gastos/Index')
                ->has('gastos.data', 1)
                ->has('categorias')
                ->where('gastos.data.0.concepto', 'Compra de combustible')
                ->where('gastos.data.0.categoria_label', 'Combustible')
                ->where('stats.total_usd', 20)
                ->where('stats.cantidad', 1));
    }

    public function test_admin_can_register_a_usd_expense(): void
    {
        $admin = $this->createAdmin();

        $this->actingAs($admin)
            ->post(route('gastos.store'), $this->payload())
            ->assertRedirect(route('gastos.index'))
            ->assertSessionHas('success', 'Gasto registrado correctamente.');

        $this->assertDatabaseHas('gastos', [
            'categoria' => Gasto::CATEGORIA_COMBUSTIBLE,
            'concepto' => 'Compra de combustible',
            'moneda' => 'USD',
            'monto' => 15.5,
            'tasa' => 1,
            'monto_usd' => 15.5,
            'creado_por' => $admin->id,
        ]);
    }

    public function test_admin_can_register_a_ves_expense_with_an_explicit_rate(): void
    {
        $admin = $this->createAdmin();

        $this->actingAs($admin)
            ->post(route('gastos.store'), [
                ...$this->payload(),
                'moneda' => 'VES',
                'monto' => '500.00',
                'tasa' => '50.0000',
            ])
            ->assertRedirect(route('gastos.index'));

        $this->assertDatabaseHas('gastos', [
            'moneda' => 'VES',
            'tasa' => 50,
            'monto' => 500,
            'monto_usd' => 10,
        ]);
    }

    public function test_ves_expense_uses_the_active_rate_when_none_is_sent(): void
    {
        $admin = $this->createAdmin();
        TasaCambio::factory()->create([
            'moneda' => 'USD',
            'tasa' => 40,
            'activo' => true,
        ]);

        $this->actingAs($admin)
            ->post(route('gastos.store'), [
                ...$this->payload(),
                'moneda' => 'VES',
                'monto' => '400.00',
            ])
            ->assertRedirect(route('gastos.index'));

        $this->assertDatabaseHas('gastos', [
            'tasa' => 40,
            'monto' => 400,
            'monto_usd' => 10,
        ]);
    }

    public function test_expense_requires_valid_data(): void
    {
        $admin = $this->createAdmin();

        $this->actingAs($admin)
            ->post(route('gastos.store'), [])
            ->assertSessionHasErrors(['fecha', 'categoria', 'concepto', 'monto', 'moneda']);

        $this->assertDatabaseCount('gastos', 0);
    }

    public function test_admin_can_update_an_expense(): void
    {
        $admin = $this->createAdmin();
        $gasto = Gasto::factory()->create([
            'categoria' => Gasto::CATEGORIA_COMBUSTIBLE,
            'concepto' => 'Compra de combustible',
            'moneda' => 'USD',
            'tasa' => 1,
            'monto' => 10,
            'monto_usd' => 10,
        ]);

        $this->actingAs($admin)
            ->put(route('gastos.update', $gasto), [
                'fecha' => now()->toDateString(),
                'categoria' => Gasto::CATEGORIA_SERVICIOS,
                'concepto' => 'Pago de internet',
                'moneda' => 'VES',
                'monto' => '600.00',
                'tasa' => '60.0000',
                'referencia' => 'FAC-001',
                'notas' => 'Servicio mensual',
            ])
            ->assertRedirect(route('gastos.index'))
            ->assertSessionHas('success', 'Gasto actualizado correctamente.');

        $this->assertDatabaseHas('gastos', [
            'id' => $gasto->id,
            'categoria' => Gasto::CATEGORIA_SERVICIOS,
            'concepto' => 'Pago de internet',
            'moneda' => 'VES',
            'monto' => 600,
            'tasa' => 60,
            'monto_usd' => 10,
            'referencia' => 'FAC-001',
        ]);
    }

    public function test_admin_can_delete_an_expense(): void
    {
        $admin = $this->createAdmin();
        $gasto = Gasto::factory()->create();

        $this->actingAs($admin)
            ->delete(route('gastos.destroy', $gasto))
            ->assertRedirect(route('gastos.index'))
            ->assertSessionHas('success', 'Gasto eliminado correctamente.');

        $this->assertModelMissing($gasto);
    }

    public function test_admin_can_filter_expenses(): void
    {
        $admin = $this->createAdmin();
        Gasto::factory()->create([
            'categoria' => Gasto::CATEGORIA_COMBUSTIBLE,
            'concepto' => 'Combustible',
            'fecha' => '2026-01-10',
        ]);
        Gasto::factory()->create([
            'categoria' => Gasto::CATEGORIA_SERVICIOS,
            'concepto' => 'Internet',
            'fecha' => '2026-02-10',
        ]);

        $this->actingAs($admin)
            ->get(route('gastos.index', [
                'categoria' => Gasto::CATEGORIA_COMBUSTIBLE,
                'desde' => '2026-01-01',
                'hasta' => '2026-01-31',
            ]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('gastos.data', 1)
                ->where('gastos.data.0.concepto', 'Combustible')
                ->where('filters.categoria', Gasto::CATEGORIA_COMBUSTIBLE)
                ->where('filters.desde', '2026-01-01')
                ->where('filters.hasta', '2026-01-31'));
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(): array
    {
        return [
            'fecha' => now()->toDateString(),
            'categoria' => Gasto::CATEGORIA_COMBUSTIBLE,
            'concepto' => 'Compra de combustible',
            'moneda' => 'USD',
            'monto' => '15.50',
            'referencia' => 'FAC-100',
            'notas' => 'Tanque lleno',
        ];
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
