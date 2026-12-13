<?php

namespace Tests\Feature;

use App\Models\Pedido;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class PedidoFotoApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(DatabaseSeeder::class);

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function test_las_fotos_del_pedido_se_guardan_fuera_de_public_pedidos(): void
    {
        $client = User::query()->where('email', 'cliente@example.com')->firstOrFail();

        Sanctum::actingAs($client);

        $this->postJson(route('api.pedidos.store'), [
            'tracking_mrw' => 'TRK-FOTO-0001',
            'tipo_servicio' => Pedido::SERVICE_TYPE_STANDARD,
            'rango_peso' => Pedido::WEIGHT_UNDER_2,
            'tipo_paquete' => Pedido::PACKAGE_ENVELOPE,
            'tipo_seguro' => Pedido::INSURANCE_BASIC,
            'sector_entrega' => 'Centro, Carúpano',
            'fotos' => [UploadedFile::fake()->image('foto.jpg')],
        ])->assertCreated();

        $pedido = Pedido::query()->latest('id')->firstOrFail();
        $documento = $pedido->documentos()->where('tipo', 'foto_pedido')->firstOrFail();

        $this->assertStringStartsWith('uploads/pedidos/'.$pedido->id.'/', $documento->path);
        $this->assertFileExists(public_path($documento->path));

        @unlink(public_path($documento->path));
    }
}
