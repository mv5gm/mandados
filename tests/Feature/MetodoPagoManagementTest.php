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
        MetodoPago::query()->forceDelete();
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
            'moneda' => 'USD',
            'es_empresa' => true,
            'conductor_id' => null,
            'banco' => null,
            'titular' => 'Mandados Paria',
            'referencia_requerida' => true,
            'activo' => true,
        ]);
    }

    public function test_los_campos_se_validan_y_guardan_segun_el_tipo(): void
    {
        $admin = $this->createAdmin();

        $payload = $this->companyPayload();
        $payload['tipo'] = 'transferencia_ves';
        $payload['nombre'] = 'Transferencia bancaria';
        $payload['cuenta'] = null;
        $payload['tipo_cuenta'] = null;
        $payload['cedula'] = null;

        $this->actingAs($admin)
            ->post(route('metodos-pago.store'), $payload)
            ->assertSessionHasErrors(['tipo_cuenta', 'cuenta', 'cedula']);

        $payload['cuenta'] = '0134-0000-0000-0000-0000';
        $payload['tipo_cuenta'] = 'Ahorro';
        $payload['cedula'] = 'J-000000000-0';

        $this->actingAs($admin)
            ->post(route('metodos-pago.store'), $payload)
            ->assertRedirect(route('metodos-pago.index'));

        $this->assertDatabaseHas('metodos_pago', [
            'tipo' => 'transferencia_ves',
            'banco' => 'Banco de Venezuela',
            'cuenta' => '0134-0000-0000-0000-0000',
            'tipo_cuenta' => 'Ahorro',
            'titular' => 'Mandados Paria',
            'cedula' => 'J-000000000-0',
            'telefono' => null,
            'email' => null,
        ]);
    }

    public function test_los_metodos_en_efectivo_no_guardan_datos_de_cuenta(): void
    {
        $admin = $this->createAdmin();

        $payload = $this->companyPayload();
        $payload['nombre'] = 'Efectivo Bs';
        $payload['tipo'] = 'efectivo_ves';

        $this->actingAs($admin)
            ->post(route('metodos-pago.store'), $payload)
            ->assertRedirect(route('metodos-pago.index'));

        $this->assertDatabaseHas('metodos_pago', [
            'nombre' => 'Efectivo Bs',
            'tipo' => 'efectivo_ves',
            'moneda' => 'VES',
            'referencia_requerida' => false,
            'banco' => null,
            'cuenta' => null,
            'tipo_cuenta' => null,
            'telefono' => null,
            'email' => null,
        ]);
    }

    public function test_los_tipos_incluyen_los_campos_configurados(): void
    {
        $admin = $this->createAdmin();

        $this->actingAs($admin)
            ->get(route('metodos-pago.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('MetodosPago/Index')
                ->where('tipos', function ($tipos): bool {
                    $tipos = collect($tipos)->keyBy('value');
                    $claves = fn (string $tipo): array => collect(
                        $tipos[$tipo]['campos'] ?? [],
                    )->pluck('clave')->all();

                    return $claves('transferencia_ves') === [
                        'banco',
                        'cuenta',
                        'tipo_cuenta',
                        'titular',
                        'cedula',
                    ]
                        && $claves('pago_movil') === ['banco', 'telefono', 'cedula']
                        && $claves('efectivo_usd') === []
                        && $claves('efectivo_ves') === []
                        && $claves('zinli') === ['email', 'titular']
                        && $claves('zelle') === ['email', 'titular']
                        && $claves('binance') === ['email', 'id_billetera']
                        && $claves('paypal') === ['email']
                        && $claves('airtm') === ['email']
                        && $claves('wally') === ['telefono']
                        && $claves('bybit') === ['email'];
                }));
    }

    public function test_la_moneda_y_la_referencia_se_toman_de_la_configuracion_del_tipo(): void
    {
        $admin = $this->createAdmin();

        $payload = $this->companyPayload();
        $payload['tipo'] = 'efectivo_ves';
        $payload['nombre'] = 'Efectivo Bs';
        $payload['moneda'] = 'USD';
        $payload['referencia_requerida'] = true;

        $this->actingAs($admin)
            ->post(route('metodos-pago.store'), $payload)
            ->assertRedirect(route('metodos-pago.index'));

        $this->assertDatabaseHas('metodos_pago', [
            'nombre' => 'Efectivo Bs',
            'tipo' => 'efectivo_ves',
            'moneda' => 'VES',
            'referencia_requerida' => false,
        ]);
    }

    public function test_los_tipos_de_metodo_de_pago_incluyen_su_configuracion(): void
    {
        $admin = $this->createAdmin();

        $this->actingAs($admin)
            ->get(route('metodos-pago.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('MetodosPago/Index')
                ->where('tipos', function ($tipos): bool {
                    $tipos = collect($tipos);

                    $efectivoUsd = $tipos->firstWhere('value', 'efectivo_usd');
                    $zelle = $tipos->firstWhere('value', 'zelle');
                    $pagoMovil = $tipos->firstWhere('value', 'pago_movil');

                    return $efectivoUsd !== null
                        && $efectivoUsd['moneda'] === 'USD'
                        && $efectivoUsd['referencia_requerida'] === false
                        && $zelle !== null
                        && $zelle['moneda'] === 'USD'
                        && $zelle['referencia_requerida'] === true
                        && $pagoMovil !== null
                        && $pagoMovil['moneda'] === 'VES'
                        && $pagoMovil['referencia_requerida'] === true;
                }));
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
            ->assertSessionHas('success', 'Método de pago movido a la papelera correctamente.');

        $this->assertSoftDeleted($metodo);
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

    public function test_a_company_type_can_be_reused_after_soft_deleting_the_method(): void
    {
        $admin = $this->createAdmin();

        $metodo = MetodoPago::factory()->empresa()->create([
            'tipo' => 'efectivo_usd',
            'nombre' => 'Efectivo USD',
        ]);
        $metodo->delete();

        $payload = $this->companyPayload();
        $payload['tipo'] = 'efectivo_usd';
        $payload['nombre'] = 'Efectivo USD';

        $this->actingAs($admin)
            ->post(route('metodos-pago.store'), $payload)
            ->assertRedirect(route('metodos-pago.index'))
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('metodos_pago', [
            'tipo' => 'efectivo_usd',
            'es_empresa' => true,
            'deleted_at' => null,
        ]);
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
            'email' => 'pagos@mandadosparia.com',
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

    public function test_admin_can_see_deleted_payment_methods_trash(): void
    {
        $admin = $this->createAdmin();
        $metodo = MetodoPago::factory()->empresa()->create(['nombre' => 'Zelle borrado']);
        $metodo->delete();

        $this->actingAs($admin)
            ->get(route('metodos-pago.trash'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('MetodosPago/Trash')
                ->has('metodos.data', 1)
                ->where('metodos.data.0.id', $metodo->id));
    }

    public function test_admin_can_restore_deleted_payment_methods(): void
    {
        $admin = $this->createAdmin();
        $metodo = MetodoPago::factory()->empresa()->create();
        $metodo->delete();

        $this->actingAs($admin)
            ->post(route('metodos-pago.restore', $metodo))
            ->assertRedirect(route('metodos-pago.trash'))
            ->assertSessionHas('success');

        $this->assertNotSoftDeleted($metodo->fresh());
    }

    public function test_admin_can_permanently_delete_payment_methods(): void
    {
        $admin = $this->createAdmin();
        $metodo = MetodoPago::factory()->empresa()->create();
        $metodo->delete();

        $this->actingAs($admin)
            ->delete(route('metodos-pago.force-destroy', $metodo))
            ->assertRedirect(route('metodos-pago.trash'))
            ->assertSessionHas('success');

        $this->assertDatabaseMissing('metodos_pago', ['id' => $metodo->id]);
    }

    public function test_non_admin_user_cannot_restore_or_force_delete_payment_methods(): void
    {
        $client = $this->createClient();
        $metodo = MetodoPago::factory()->empresa()->create();
        $metodo->delete();

        $this->actingAs($client)->post(route('metodos-pago.restore', $metodo))->assertForbidden();
        $this->actingAs($client)->delete(route('metodos-pago.force-destroy', $metodo))->assertForbidden();
    }
}
