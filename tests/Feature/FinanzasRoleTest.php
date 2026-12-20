<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class FinanzasRoleTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function test_finanzas_role_exists_with_the_financial_permissions(): void
    {
        $role = Role::query()->where('name', 'finanzas')->firstOrFail();

        $permisos = $role->permissions->pluck('name');

        foreach ([
            'ingresos.ver',
            'ingresos.crear',
            'ingresos.editar',
            'ingresos.eliminar',
            'otros_ingresos.ver',
            'otros_ingresos.crear',
            'otros_ingresos.editar',
            'otros_ingresos.eliminar',
            'gastos.ver',
            'gastos.crear',
            'gastos.editar',
            'gastos.eliminar',
            'pagos.ver',
            'pagos.verificar',
            'billeteras.ver',
            'reportes.ver',
            'tasas_cambio.ver',
        ] as $permiso) {
            $this->assertTrue(
                $permisos->contains($permiso),
                "El rol finanzas no tiene el permiso {$permiso}.",
            );
        }
    }

    public function test_finanzas_user_can_access_the_financial_modules_and_dashboard(): void
    {
        $user = User::factory()->create();
        $user->assignRole('finanzas');

        $this->actingAs($user)->get(route('dashboard'))->assertOk();
        $this->actingAs($user)->get(route('ingresos.index'))->assertOk();
        $this->actingAs($user)->get(route('otros-ingresos.index'))->assertOk();
        $this->actingAs($user)->get(route('gastos.index'))->assertOk();
        $this->actingAs($user)->get(route('tasas-cambio.index'))->assertOk();
    }

    public function test_finanzas_user_cannot_access_users_or_roles_modules(): void
    {
        $user = User::factory()->create();
        $user->assignRole('finanzas');

        $this->actingAs($user)->get(route('users.index'))->assertForbidden();
        $this->actingAs($user)->get(route('roles.index'))->assertForbidden();
    }

    public function test_admin_keeps_access_to_the_financial_modules(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');

        $this->actingAs($admin)->get(route('ingresos.index'))->assertOk();
        $this->actingAs($admin)->get(route('otros-ingresos.index'))->assertOk();
        $this->actingAs($admin)->get(route('gastos.index'))->assertOk();
    }
}
