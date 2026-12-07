<?php

namespace Tests\Feature;

use App\Models\Gasto;
use App\Models\OtroIngreso;
use App\Models\Pago;
use App\Models\Pedido;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class DashboardStatisticsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);
    }

    public function test_guest_is_redirected_to_login(): void
    {
        $this->get(route('dashboard'))
            ->assertRedirect(route('login'));
    }

    public function test_admin_sees_income_expense_and_profit_statistics(): void
    {
        $admin = $this->createAdmin();
        $pedido = Pedido::factory()->create();

        Pago::factory()->create([
            'pedido_id' => $pedido->id,
            'cliente_id' => $pedido->cliente_id,
            'monto_usd' => 30,
            'estado' => Pago::ESTADO_VERIFICADO,
            'created_at' => now(),
        ]);

        Pago::factory()->create([
            'pedido_id' => $pedido->id,
            'cliente_id' => $pedido->cliente_id,
            'monto_usd' => 5,
            'estado' => Pago::ESTADO_RECHAZADO,
            'created_at' => now(),
        ]);

        Gasto::factory()->create([
            'moneda' => 'USD',
            'tasa' => 1,
            'monto' => 12,
            'monto_usd' => 12,
            'fecha' => today(),
        ]);

        OtroIngreso::factory()->create([
            'moneda' => 'USD',
            'tasa' => 1,
            'monto' => 7,
            'monto_usd' => 7,
            'fecha' => today(),
        ]);

        $this->actingAs($admin)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Dashboard')
                ->where('finanzas.totales.ingresos', 30)
                ->where('finanzas.totales.gastos', 12)
                ->where('finanzas.totales.ganancia', 18)
                ->where('finanzas.totales.otros_ingresos', 7)
                ->where('finanzas.totales.otros_ingresos_mes', 7)
                ->where('finanzas.totales.otros_ingresos_hoy', 7)
                ->where('finanzas.totales.ingresos_mes', 30)
                ->where('finanzas.totales.gastos_mes', 12)
                ->where('finanzas.totales.ganancia_mes', 18)
                ->has('finanzas.dias', 30)
                ->has('finanzas.meses', 12)
                ->where('finanzas.dias.29.fecha', today()->toDateString())
                ->where('finanzas.dias.29.ingresos', 30)
                ->where('finanzas.dias.29.gastos', 12)
                ->where('finanzas.dias.29.ganancia', 18)
                ->where('finanzas.meses.11.clave', now()->format('Y-m'))
                ->where('finanzas.meses.11.ingresos', 30)
                ->where('finanzas.meses.11.gastos', 12)
                ->where('finanzas.meses.11.ganancia', 18));
    }

    public function test_non_admin_user_does_not_receive_financial_data(): void
    {
        $client = $this->createClient();

        $this->actingAs($client)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Dashboard')
                ->where('finanzas', null)
                ->where('roles.0', 'cliente'));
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
