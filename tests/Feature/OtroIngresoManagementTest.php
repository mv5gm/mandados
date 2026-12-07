<?php

namespace Tests\Feature;

use App\Models\OtroIngreso;
use App\Models\TasaCambio;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class OtroIngresoManagementTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);
    }

    public function test_guest_is_redirected_to_login(): void
    {
        $this->get(route('otros-ingresos.index'))
            ->assertRedirect(route('login'));
    }

    public function test_non_admin_user_cannot_manage_other_incomes(): void
    {
        $client = $this->createClient();
        $ingreso = OtroIngreso::factory()->create();

        $payload = $this->payload();

        $this->actingAs($client)
            ->get(route('otros-ingresos.index'))
            ->assertForbidden();

        $this->actingAs($client)
            ->post(route('otros-ingresos.store'), $payload)
            ->assertForbidden();

        $this->actingAs($client)
            ->put(route('otros-ingresos.update', $ingreso), $payload)
            ->assertForbidden();

        $this->actingAs($client)
            ->delete(route('otros-ingresos.destroy', $ingreso))
            ->assertForbidden();

        $this->assertModelExists($ingreso);
    }

    public function test_admin_can_list_other_incomes(): void
    {
        $admin = $this->createAdmin();
        OtroIngreso::factory()->create([
            'concepto' => 'Aporte externo',
            'moneda' => 'USD',
            'tasa' => 1,
            'monto' => 100,
            'monto_usd' => 100,
            'fecha' => today(),
        ]);

        $this->actingAs($admin)
            ->get(route('otros-ingresos.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('OtrosIngresos/Index')
                ->has('ingresos.data', 1)
                ->where('ingresos.data.0.concepto', 'Aporte externo')
                ->where('stats.total_usd', 100)
                ->where('stats.cantidad', 1));
    }

    public function test_admin_can_register_a_usd_other_income(): void
    {
        $admin = $this->createAdmin();

        $this->actingAs($admin)
            ->post(route('otros-ingresos.store'), $this->payload())
            ->assertRedirect(route('otros-ingresos.index'))
            ->assertSessionHas('success', 'Ingreso externo registrado correctamente.');

        $this->assertDatabaseHas('otros_ingresos', [
            'concepto' => 'Aporte externo',
            'moneda' => 'USD',
            'monto' => 150,
            'tasa' => 1,
            'monto_usd' => 150,
            'creado_por' => $admin->id,
        ]);
    }

    public function test_admin_can_register_a_ves_other_income_with_explicit_rate(): void
    {
        $admin = $this->createAdmin();

        $this->actingAs($admin)
            ->post(route('otros-ingresos.store'), [
                ...$this->payload(),
                'moneda' => 'VES',
                'monto' => '500.00',
                'tasa' => '50.0000',
            ])
            ->assertRedirect(route('otros-ingresos.index'));

        $this->assertDatabaseHas('otros_ingresos', [
            'moneda' => 'VES',
            'monto' => 500,
            'tasa' => 50,
            'monto_usd' => 10,
        ]);
    }

    public function test_ves_other_income_uses_active_rate_when_none_is_sent(): void
    {
        $admin = $this->createAdmin();
        TasaCambio::factory()->create([
            'moneda' => 'USD',
            'tasa' => 40,
            'activo' => true,
        ]);

        $this->actingAs($admin)
            ->post(route('otros-ingresos.store'), [
                ...$this->payload(),
                'moneda' => 'VES',
                'monto' => '400.00',
            ])
            ->assertRedirect(route('otros-ingresos.index'));

        $this->assertDatabaseHas('otros_ingresos', [
            'tasa' => 40,
            'monto' => 400,
            'monto_usd' => 10,
        ]);
    }

    public function test_other_income_requires_valid_data(): void
    {
        $admin = $this->createAdmin();

        $this->actingAs($admin)
            ->post(route('otros-ingresos.store'), [])
            ->assertSessionHasErrors(['fecha', 'concepto', 'monto', 'moneda']);

        $this->assertDatabaseCount('otros_ingresos', 0);
    }

    public function test_admin_can_update_an_other_income(): void
    {
        $admin = $this->createAdmin();
        $ingreso = OtroIngreso::factory()->create([
            'concepto' => 'Aporte inicial',
            'moneda' => 'USD',
            'tasa' => 1,
            'monto' => 10,
            'monto_usd' => 10,
        ]);

        $this->actingAs($admin)
            ->put(route('otros-ingresos.update', $ingreso), [
                'fecha' => now()->toDateString(),
                'concepto' => 'Aporte ajustado',
                'moneda' => 'VES',
                'monto' => '600.00',
                'tasa' => '60.0000',
                'referencia' => 'REF-1',
                'notas' => 'Ajuste',
            ])
            ->assertRedirect(route('otros-ingresos.index'))
            ->assertSessionHas('success', 'Ingreso externo actualizado correctamente.');

        $this->assertDatabaseHas('otros_ingresos', [
            'id' => $ingreso->id,
            'concepto' => 'Aporte ajustado',
            'moneda' => 'VES',
            'monto' => 600,
            'tasa' => 60,
            'monto_usd' => 10,
            'referencia' => 'REF-1',
        ]);
    }

    public function test_admin_can_delete_an_other_income(): void
    {
        $admin = $this->createAdmin();
        $ingreso = OtroIngreso::factory()->create();

        $this->actingAs($admin)
            ->delete(route('otros-ingresos.destroy', $ingreso))
            ->assertRedirect(route('otros-ingresos.index'))
            ->assertSessionHas('success', 'Ingreso externo eliminado correctamente.');

        $this->assertModelMissing($ingreso);
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(): array
    {
        return [
            'fecha' => now()->toDateString(),
            'concepto' => 'Aporte externo',
            'moneda' => 'USD',
            'monto' => '150.00',
            'referencia' => 'EXT-100',
            'notas' => 'Ingreso fuera de pedidos',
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
