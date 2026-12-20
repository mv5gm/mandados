<?php

namespace Tests\Feature;

use App\Models\Conductor;
use App\Models\MetodoPago;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class MetodoPagoConductorApiTest extends TestCase
{
    use RefreshDatabase;

    private User $driver;

    private Conductor $conductor;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(DatabaseSeeder::class);

        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->driver = User::query()->where('email', 'motorizado@example.com')->firstOrFail();
        $this->conductor = Conductor::query()->where('usuario_id', $this->driver->id)->firstOrFail();
    }

    public function test_el_conductor_solo_ve_sus_propios_metodos_de_pago(): void
    {
        MetodoPago::factory()->create([
            'conductor_id' => $this->conductor->id,
            'nombre' => 'Mi cuenta',
        ]);

        $otroConductor = Conductor::factory()->create();
        MetodoPago::factory()->create([
            'conductor_id' => $otroConductor->id,
            'nombre' => 'Cuenta de otro conductor',
        ]);

        Sanctum::actingAs($this->driver);

        $this->getJson(route('api.metodos-pago.index'))
            ->assertOk()
            ->assertJsonCount(1, 'metodos')
            ->assertJsonPath('metodos.0.nombre', 'Mi cuenta');
    }

    public function test_el_conductor_puede_crear_su_metodo_de_pago_y_conservar_un_solo_predeterminado(): void
    {
        $existente = MetodoPago::factory()->create([
            'conductor_id' => $this->conductor->id,
            'predeterminado' => true,
        ]);

        $otroConductor = Conductor::factory()->create();

        Sanctum::actingAs($this->driver);

        $payload = $this->payload();
        // El cliente no puede cambiar el dueño ni el ámbito del método.
        $payload['es_empresa'] = true;
        $payload['conductor_id'] = $otroConductor->id;

        $this->postJson(route('api.metodos-pago.store'), $payload)
            ->assertCreated()
            ->assertJsonPath('metodo.conductor_id', $this->conductor->id)
            ->assertJsonPath('metodo.predeterminado', true);

        $this->assertDatabaseHas('metodos_pago', [
            'nombre' => 'Pago móvil Banesco',
            'tipo' => MetodoPago::TIPO_PAGO_MOVIL,
            'es_empresa' => false,
            'conductor_id' => $this->conductor->id,
            'predeterminado' => true,
        ]);

        $this->assertDatabaseHas('metodos_pago', [
            'id' => $existente->id,
            'predeterminado' => false,
        ]);
    }

    public function test_el_conductor_puede_actualizar_y_eliminar_sus_metodos_de_pago(): void
    {
        $metodo = MetodoPago::factory()->create([
            'conductor_id' => $this->conductor->id,
            'nombre' => 'Cuenta anterior',
        ]);

        Sanctum::actingAs($this->driver);

        $this->putJson(route('api.metodos-pago.update', $metodo), [
            ...$this->payload(),
            'nombre' => 'Cuenta actualizada',
            'predeterminado' => true,
        ])
            ->assertOk()
            ->assertJsonPath('metodo.nombre', 'Cuenta actualizada')
            ->assertJsonPath('metodo.predeterminado', true);

        $this->deleteJson(route('api.metodos-pago.destroy', $metodo))->assertOk();

        $this->assertSoftDeleted('metodos_pago', ['id' => $metodo->id]);
    }

    public function test_el_conductor_no_puede_modificar_metodos_de_otro_conductor(): void
    {
        $otroConductor = Conductor::factory()->create();
        $ajeno = MetodoPago::factory()->create([
            'conductor_id' => $otroConductor->id,
        ]);

        Sanctum::actingAs($this->driver);

        $this->getJson(route('api.metodos-pago.show', $ajeno))->assertForbidden();
        $this->putJson(route('api.metodos-pago.update', $ajeno), $this->payload())->assertForbidden();
        $this->deleteJson(route('api.metodos-pago.destroy', $ajeno))->assertForbidden();

        $this->assertModelExists($ajeno);
    }

    public function test_el_colector_no_puede_usar_el_modulo_de_metodos_de_pago_del_conductor(): void
    {
        $colector = User::query()->where('email', 'colector@example.com')->firstOrFail();

        Sanctum::actingAs($colector);

        $this->getJson(route('api.metodos-pago.index'))->assertForbidden();
    }

    public function test_las_opciones_de_tipos_incluyen_moneda_y_referencia(): void
    {
        Sanctum::actingAs($this->driver);

        $response = $this->getJson(route('api.metodos-pago.options'))
            ->assertOk();

        $tipos = collect($response->json('tipos'));

        $this->assertTrue($tipos->contains(
            fn (array $tipo): bool => $tipo['value'] === 'efectivo_usd'
                && $tipo['moneda'] === 'USD'
                && $tipo['referencia_requerida'] === false,
        ));
        $this->assertTrue($tipos->contains(
            fn (array $tipo): bool => $tipo['value'] === 'transferencia_ves'
                && $tipo['moneda'] === 'VES'
                && $tipo['referencia_requerida'] === true,
        ));
        $this->assertTrue($tipos->contains(
            fn (array $tipo): bool => $tipo['value'] === 'zinli'
                && $tipo['moneda'] === 'USD'
                && $tipo['referencia_requerida'] === true,
        ));

        $transferencia = $tipos->firstWhere('value', 'transferencia_ves');
        $pagoMovil = $tipos->firstWhere('value', 'pago_movil');

        $this->assertSame(
            ['banco', 'cuenta', 'tipo_cuenta', 'titular', 'cedula'],
            collect($transferencia['campos'])->pluck('clave')->all(),
        );
        $this->assertSame(
            ['banco', 'telefono', 'cedula'],
            collect($pagoMovil['campos'])->pluck('clave')->all(),
        );
    }

    public function test_el_conductor_debe_completar_los_campos_configurados_para_el_tipo(): void
    {
        $payload = $this->payload();
        unset($payload['banco'], $payload['telefono'], $payload['cedula']);

        Sanctum::actingAs($this->driver);

        $this->postJson(route('api.metodos-pago.store'), $payload)
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['banco', 'telefono', 'cedula']);

        $payload = $this->payload();
        $payload['tipo'] = 'transferencia_ves';
        $payload['tipo_cuenta'] = 'Corriente';

        $this->postJson(route('api.metodos-pago.store'), $payload)
            ->assertCreated()
            ->assertJsonPath('metodo.tipo', 'transferencia_ves')
            ->assertJsonPath('metodo.tipo_cuenta', 'Corriente')
            ->assertJsonPath('metodo.telefono', null)
            ->assertJsonPath('metodo.id_billetera', null);
    }

    public function test_el_servidor_aplica_la_configuracion_del_tipo_al_registrar_un_metodo(): void
    {
        $payload = $this->payload();
        $payload['tipo'] = 'efectivo_ves';
        $payload['moneda'] = 'USD';
        $payload['referencia_requerida'] = true;

        Sanctum::actingAs($this->driver);

        $this->postJson(route('api.metodos-pago.store'), $payload)
            ->assertCreated()
            ->assertJsonPath('metodo.moneda', 'VES')
            ->assertJsonPath('metodo.referencia_requerida', false);
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(): array
    {
        return [
            'nombre' => 'Pago móvil Banesco',
            'tipo' => MetodoPago::TIPO_PAGO_MOVIL,
            'moneda' => 'VES',
            'referencia_requerida' => true,
            'banco' => 'Banesco',
            'titular' => 'José Martínez',
            'cedula' => 'V-23056789',
            'cuenta' => '0134-0000-0000-0000-0000',
            'telefono' => '0414-0000000',
            'email' => 'motorizado@example.com',
            'id_billetera' => null,
            'predeterminado' => true,
            'activo' => true,
        ];
    }
}
