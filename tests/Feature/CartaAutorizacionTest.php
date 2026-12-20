<?php

namespace Tests\Feature;

use App\Models\Conductor;
use App\Models\Pedido;
use App\Models\User;
use App\Models\Viaje;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class CartaAutorizacionTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);

        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->admin = User::factory()->create();
        $this->admin->givePermissionTo(['pedidos.ver', 'viajes.ver']);
    }

    public function test_guests_cannot_download_the_authorization_letter(): void
    {
        $pedido = $this->pedidoConConductor();

        $this->get(route('orders.carta-autorizacion', $pedido))
            ->assertRedirect(route('login'));
    }

    public function test_users_without_permission_cannot_download_the_authorization_letter(): void
    {
        $pedido = $this->pedidoConConductor();
        $user = User::factory()->create();

        $this->actingAs($user)
            ->get(route('orders.carta-autorizacion', $pedido))
            ->assertForbidden();
    }

    public function test_admins_can_download_the_authorization_letter_as_pdf(): void
    {
        $pedido = $this->pedidoConConductor();

        $response = $this->actingAs($this->admin)
            ->get(route('orders.carta-autorizacion', $pedido));

        $response->assertOk();
        $response->assertHeader('content-type', 'application/pdf');
        $response->assertHeader(
            'content-disposition',
            'attachment; filename=carta-autorizacion-'.$pedido->code.'.pdf',
        );

        $contenido = $response->getContent();

        $this->assertIsString($contenido);
        $this->assertStringStartsWith('%PDF-', $contenido);
    }

    public function test_the_letter_requires_the_order_to_have_an_assigned_driver(): void
    {
        $pedido = Pedido::factory()->create([
            'cliente_id' => User::factory()->create()->id,
            'viaje_id' => null,
        ]);

        $this->actingAs($this->admin)
            ->get(route('orders.carta-autorizacion', $pedido))
            ->assertStatus(422);
    }

    public function test_the_authorization_letter_route_is_named(): void
    {
        $this->assertTrue(Route::has('orders.carta-autorizacion'));
        $this->assertTrue(Route::has('viajes.carta-autorizacion'));
    }

    public function test_admins_can_download_all_the_letters_of_a_trip(): void
    {
        $conductor = Conductor::factory()->aprobado()->create();
        $viaje = Viaje::factory()->asignado()->create([
            'conductor_id' => $conductor->id,
        ]);

        foreach (range(1, 2) as $ignored) {
            Pedido::factory()->create([
                'cliente_id' => User::factory()->create()->id,
                'viaje_id' => $viaje->id,
            ]);
        }

        $response = $this->actingAs($this->admin)
            ->get(route('viajes.carta-autorizacion', $viaje));

        $response->assertOk();
        $response->assertHeader('content-type', 'application/pdf');
        $response->assertHeader(
            'content-disposition',
            'attachment; filename=cartas-autorizacion-'.$viaje->code.'.pdf',
        );

        $this->assertStringStartsWith('%PDF-', (string) $response->getContent());
    }

    public function test_the_trip_letter_requires_orders_with_a_client(): void
    {
        $conductor = Conductor::factory()->aprobado()->create();
        $viaje = Viaje::factory()->asignado()->create([
            'conductor_id' => $conductor->id,
        ]);

        $this->actingAs($this->admin)
            ->get(route('viajes.carta-autorizacion', $viaje))
            ->assertStatus(422);
    }

    private function pedidoConConductor(): Pedido
    {
        $cliente = User::factory()->create([
            'cedula' => 'V-12345678',
            'phone' => '04141234567',
        ]);

        $conductor = Conductor::factory()->aprobado()->create();
        $viaje = Viaje::factory()->asignado()->create([
            'conductor_id' => $conductor->id,
        ]);

        return Pedido::factory()->create([
            'cliente_id' => $cliente->id,
            'viaje_id' => $viaje->id,
        ]);
    }
}
