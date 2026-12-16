<?php

namespace Tests\Feature;

use App\Models\Conductor;
use App\Models\DocumentoConductor;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class ConductorManagementTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $conductorUser;

    private Conductor $conductor;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(DatabaseSeeder::class);

        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->admin = User::query()->where('email', 'admin@example.com')->firstOrFail();

        $this->conductorUser = User::factory()->create([
            'name' => 'Conductor Pendiente',
            'email' => 'pendiente@example.com',
            'cedula' => '27111222',
            'status' => User::STATUS_PENDING,
        ]);
        $this->conductorUser->syncRoles(['conductor']);

        $this->conductor = Conductor::factory()->create([
            'usuario_id' => $this->conductorUser->id,
            'placa' => 'PEND-01',
            'estatus' => Conductor::ESTATUS_PENDIENTE,
        ]);
    }

    public function test_guests_cannot_access_driver_management(): void
    {
        $this->get(route('conductores.index'))->assertRedirect(route('login'));
    }

    public function test_users_without_permission_cannot_access_driver_management(): void
    {
        $user = User::query()->where('email', 'demo@example.com')->firstOrFail();

        $this->actingAs($user)->get(route('conductores.index'))->assertForbidden();
    }

    public function test_admins_can_see_pending_drivers(): void
    {
        $this->actingAs($this->admin)
            ->get(route('conductores.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Conductores/Index')
                ->has('conductores.data')
                ->where('stats.pendientes', 1)
                ->has('estatusOpciones'));
    }

    public function test_admins_can_approve_a_driver_account(): void
    {
        $documento = DocumentoConductor::factory()->pendiente()->create([
            'conductor_id' => $this->conductor->id,
        ]);

        $this->actingAs($this->admin)
            ->post(route('conductores.aprobar', $this->conductor))
            ->assertRedirect();

        $this->conductor->refresh();
        $this->conductorUser->refresh();
        $documento->refresh();

        $this->assertSame(Conductor::ESTATUS_APROBADO, $this->conductor->estatus);
        $this->assertSame(User::STATUS_ACTIVE, $this->conductorUser->status);
        $this->assertSame($this->admin->id, $this->conductor->aprobado_por);
        $this->assertNotNull($this->conductor->aprobado_el);
        $this->assertSame(DocumentoConductor::ESTADO_APROBADO, $documento->estado);
        $this->assertSame($this->admin->id, $documento->revision_por);
    }

    public function test_admins_can_reject_a_driver_account_with_a_reason(): void
    {
        $this->actingAs($this->admin)
            ->post(route('conductores.rechazar', $this->conductor), [
                'motivo' => 'La licencia está vencida.',
            ])
            ->assertRedirect();

        $this->conductor->refresh();
        $this->conductorUser->refresh();

        $this->assertSame(Conductor::ESTATUS_RECHAZADO, $this->conductor->estatus);
        $this->assertSame('La licencia está vencida.', $this->conductor->motivo_rechazo);
        $this->assertSame(User::STATUS_SUSPENDED, $this->conductorUser->status);
    }

    public function test_a_rejection_reason_is_required(): void
    {
        $this->actingAs($this->admin)
            ->post(route('conductores.rechazar', $this->conductor), [])
            ->assertSessionHasErrors('motivo');

        $this->assertSame(
            Conductor::ESTATUS_PENDIENTE,
            $this->conductor->fresh()->estatus,
        );
    }
}
