<?php

namespace Tests\Feature;

use App\Models\Conductor;
use App\Models\MetodoPago;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class MetodoPagoManagementTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);

        // La migración carga las cuentas de la empresa desde la configuración.
        MetodoPago::query()->delete();
    }

    public function test_guest_is_redirected_to_login(): void
    {
        $this->get(route('metodos-pago.index'))
            ->assertRedirect(route('login'));
    }

    public function test_non_admin_user_cannot_manage_payment_methods(): void
    {
        $client = $this->createClient();
        $metodo = MetodoPago::factory()->empresa()->create();

        $this->actingAs($client)
            ->get(route('metodos-pago.index'))
            ->assertForbidden();

        $this->actingAs($client)
            ->post(route('metodos-pago.store'), $this->companyPayload())
            ->assertForbidden();

        $this->actingAs($client)
            ->put(route('metodos-pago.update', $metodo), $this->companyPayload())
            ->assertForbidden();

        $this->actingAs($client)
            ->delete(route('metodos-pago.destroy', $metodo))
            ->assertForbidden();

        $this->assertModelExists($metodo);
    }

    public function test_admin_can_list_payment_methods(): void
    {
        $admin = $this->createAdmin();
        MetodoPago::factory()->empresa()->create([
            'nombre' => 'Transferencia Bs',
            'activo' => true,
        ]);
        MetodoPago::factory()->create([
            'nombre' => 'Pago móvil',
            'activo' => false,
        ]);

        $this->actingAs($admin)
            ->get(route('metodos-pago.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('MetodosPago/Index')
                ->has('metodos.data', 2)
                ->has('conductores')
                ->has('tipos')
                ->where('stats.total', 2)
                ->where('stats.empresa', 1)
                ->where('stats.conductores', 1)
                ->where('stats.activos', 1));
    }

    public function test_admin_can_filter_payment_methods_by_scope_and_status(): void
    {
        $admin = $this->createAdmin();
        MetodoPago::factory()->empresa()->create([
            'nombre' => 'Transferencia Bs',
            'activo' => true,
        ]);
        MetodoPago::factory()->create([
            'nombre' => 'Pago móvil',
            'activo' => false,
        ]);

        $this->actingAs($admin)
            ->get(route('metodos-pago.index', [
                'ambito' => 'empresa',
                'activo' => 'activo',
            ]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('metodos.data', 1)
                ->where('metodos.data.0.nombre', 'Transferencia Bs')
                ->where('filters.ambito', 'empresa')
                ->where('filters.activo', 'activo'));
    }

    public function test_admin_can_create_a_company_payment_method(): void
    {
        $admin = $this->createAdmin();

        $this->actingAs($admin)
            ->post(route('metodos-pago.store'), $this->companyPayload())
            ->assertRedirect(route('metodos-pago.index'))
            ->assertSessionHas('success', 'Método de pago creado correctamente.');

        $this->assertDatabaseHas('metodos_pago', [
            'nombre' => 'Transferencia Bs',
            'tipo' => 'zelle',
            'moneda' => 'VES',
            'es_empresa' => true,
            'conductor_id' => null,
            'banco' => 'Banco de Venezuela',
            'titular' => 'Mandados Paria',
            'referencia_requerida' => true,
            'activo' => true,
        ]);
    }

    public function test_admin_can_create_a_driver_payment_method_and_keep_one_default(): void
    {
        $admin = $this->createAdmin();
        $conductor = Conductor::factory()->create();

        $existente = MetodoPago::factory()->create([
            'conductor_id' => $conductor->id,
            'predeterminado' => true,
        ]);

        $payload = [
            'nombre' => 'Pago móvil Banesco',
            'tipo' => MetodoPago::TIPO_PAGO_MOVIL,
            'moneda' => 'VES',
            'es_empresa' => false,
            'conductor_id' => $conductor->id,
            'referencia_requerida' => false,
            'banco' => 'Banesco',
            'titular' => 'Conductor Demo',
            'cedula' => 'V-12345678',
            'telefono' => '0414-0000000',
            'predeterminado' => true,
            'activo' => true,
        ];

        $this->actingAs($admin)
            ->post(route('metodos-pago.store'), $payload)
            ->assertRedirect(route('metodos-pago.index'));

        $this->assertDatabaseHas('metodos_pago', [
            'nombre' => 'Pago móvil Banesco',
            'es_empresa' => false,
            'conductor_id' => $conductor->id,
            'predeterminado' => true,
        ]);
        $this->assertDatabaseHas('metodos_pago', [
            'id' => $existente->id,
            'predeterminado' => false,
        ]);
    }

    public function test_admin_can_update_a_payment_method(): void
    {
        $admin = $this->createAdmin();
        $metodo = MetodoPago::factory()->empresa()->create([
            'nombre' => 'Transferencia Bs',
            'activo' => true,
        ]);

        $payload = $this->companyPayload();
        $payload['nombre'] = 'Transferencia bancaria';
        $payload['activo'] = false;

        $this->actingAs($admin)
            ->put(route('metodos-pago.update', $metodo), $payload)
            ->assertRedirect(route('metodos-pago.index'))
            ->assertSessionHas('success', 'Método de pago actualizado correctamente.');

        $this->assertDatabaseHas('metodos_pago', [
            'id' => $metodo->id,
            'nombre' => 'Transferencia bancaria',
            'activo' => false,
        ]);
    }

    public function test_admin_can_delete_a_payment_method(): void
    {
        $admin = $this->createAdmin();
        $metodo = MetodoPago::factory()->create();

        $this->actingAs($admin)
            ->delete(route('metodos-pago.destroy', $metodo))
            ->assertRedirect(route('metodos-pago.index'))
            ->assertSessionHas('success', 'Método de pago eliminado correctamente.');

        $this->assertModelMissing($metodo);
    }

    public function test_driver_methods_require_a_conductor(): void
    {
        $admin = $this->createAdmin();

        $payload = $this->companyPayload();
        $payload['es_empresa'] = false;
        $payload['conductor_id'] = null;

        $this->actingAs($admin)
            ->post(route('metodos-pago.store'), $payload)
            ->assertSessionHasErrors('conductor_id');

        $this->assertDatabaseCount('metodos_pago', 0);
    }

    public function test_company_method_types_are_unique(): void
    {
        $admin = $this->createAdmin();
        MetodoPago::factory()->empresa()->create(['tipo' => 'zelle']);

        $this->actingAs($admin)
            ->post(route('metodos-pago.store'), $this->companyPayload())
            ->assertSessionHasErrors('tipo');
    }

    /**
     * @return array<string, mixed>
     */
    private function companyPayload(): array
    {
        return [
            'nombre' => 'Transferencia Bs',
            'tipo' => 'zelle',
            'moneda' => 'VES',
            'es_empresa' => true,
            'conductor_id' => null,
            'referencia_requerida' => true,
            'banco' => 'Banco de Venezuela',
            'titular' => 'Mandados Paria',
            'cedula' => 'J-000000000-0',
            'cuenta' => '0000 0000 0000 0000 0000',
            'telefono' => '0424-0000000',
            'predeterminado' => false,
            'activo' => true,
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
