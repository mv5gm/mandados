<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class RoleManagementTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(DatabaseSeeder::class);

        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->admin = User::query()->where('email', 'admin@example.com')->firstOrFail();
    }

    public function test_guests_cannot_access_role_management(): void
    {
        $this->get(route('roles.index'))->assertRedirect(route('login'));
    }

    public function test_users_without_permission_cannot_access_role_management(): void
    {
        $user = User::query()->where('email', 'demo@example.com')->firstOrFail();

        $this->actingAs($user)->get(route('roles.index'))->assertForbidden();
    }

    public function test_admins_can_see_the_roles_list(): void
    {
        $this->actingAs($this->admin)
            ->get(route('roles.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Roles/Index')
                ->has('roles')
                ->has('permissions'));
    }

    public function test_collector_role_has_access_to_orders_and_trips(): void
    {
        $role = Role::query()->where('name', 'Colector')->firstOrFail();

        $this->assertEqualsCanonicalizing([
            'pedidos.ver',
            'pedidos.crear',
            'pedidos.editar',
            'pedidos.eliminar',
            'pedidos.validar',
            'pedidos.asignar',
            'viajes.ver',
            'viajes.crear',
            'viajes.editar',
            'viajes.eliminar',
        ], $role->permissions->pluck('name')->all());

        $user = User::factory()->create();
        $user->assignRole($role);

        $this->actingAs($user)->get(route('orders.index'))->assertOk();
        $this->actingAs($user)->get(route('viajes.index'))->assertOk();
    }

    public function test_admins_can_create_roles_with_permissions(): void
    {
        $this->actingAs($this->admin)
            ->post(route('roles.store'), [
                'name' => 'editor',
                'permissions' => ['usuarios.ver', 'usuarios.editar'],
            ])
            ->assertRedirect(route('roles.index'));

        $role = Role::findByName('editor');

        $this->assertTrue($role->hasPermissionTo('usuarios.ver'));
        $this->assertTrue($role->hasPermissionTo('usuarios.editar'));
    }

    public function test_admins_can_update_roles(): void
    {
        $role = Role::create(['name' => 'soporte', 'guard_name' => 'web']);

        $this->actingAs($this->admin)
            ->put(route('roles.update', $role), [
                'name' => 'soporte-tecnico',
                'permissions' => ['usuarios.ver'],
            ])
            ->assertRedirect(route('roles.index'));

        $role->refresh();

        $this->assertSame('soporte-tecnico', $role->name);
        $this->assertTrue($role->hasPermissionTo('usuarios.ver'));
    }

    public function test_the_admin_role_cannot_be_modified(): void
    {
        $adminRole = Role::findByName('admin');

        $this->actingAs($this->admin)
            ->put(route('roles.update', $adminRole), [
                'name' => 'super-admin',
                'permissions' => [],
            ])
            ->assertForbidden();
    }

    public function test_the_admin_role_cannot_be_deleted(): void
    {
        $adminRole = Role::findByName('admin');

        $this->actingAs($this->admin)
            ->delete(route('roles.destroy', $adminRole))
            ->assertForbidden();

        $this->assertModelExists($adminRole);
    }

    public function test_admins_can_create_permissions(): void
    {
        $this->actingAs($this->admin)
            ->post(route('permisos.store'), [
                'name' => 'viajes.aprobar',
            ])
            ->assertRedirect(route('roles.index'));

        $this->assertDatabaseHas('permissions', [
            'name' => 'viajes.aprobar',
            'guard_name' => 'web',
        ]);
    }

    public function test_permission_names_must_have_valid_format_and_be_unique(): void
    {
        $this->actingAs($this->admin)
            ->post(route('permisos.store'), [
                'name' => 'viajes aprobar',
            ])
            ->assertSessionHasErrors('name');

        $this->actingAs($this->admin)
            ->post(route('permisos.store'), [
                'name' => 'viajes.ver',
            ])
            ->assertSessionHasErrors('name');
    }

    public function test_users_without_permission_cannot_create_permissions(): void
    {
        $user = User::query()->where('email', 'demo@example.com')->firstOrFail();

        $this->actingAs($user)
            ->post(route('permisos.store'), [
                'name' => 'viajes.aprobar',
            ])
            ->assertForbidden();
    }

    public function test_admins_can_update_permissions(): void
    {
        $permission = Permission::create([
            'name' => 'viajes.prueba',
            'guard_name' => 'web',
        ]);

        $this->actingAs($this->admin)
            ->put(route('permisos.update', $permission), [
                'name' => 'viajes.aprobar',
            ])
            ->assertRedirect(route('roles.index'));

        $this->assertDatabaseHas('permissions', [
            'id' => $permission->id,
            'name' => 'viajes.aprobar',
            'guard_name' => 'web',
        ]);
    }

    public function test_permission_update_rejects_duplicate_names(): void
    {
        $permission = Permission::create([
            'name' => 'viajes.prueba',
            'guard_name' => 'web',
        ]);

        $this->actingAs($this->admin)
            ->put(route('permisos.update', $permission), [
                'name' => 'viajes.ver',
            ])
            ->assertSessionHasErrors('name');

        $this->assertDatabaseHas('permissions', [
            'id' => $permission->id,
            'name' => 'viajes.prueba',
        ]);
    }

    public function test_admins_can_delete_permissions(): void
    {
        $permission = Permission::create([
            'name' => 'viajes.prueba',
            'guard_name' => 'web',
        ]);

        $role = Role::findByName('cliente', 'web');
        $role->givePermissionTo($permission);

        $this->actingAs($this->admin)
            ->delete(route('permisos.destroy', $permission))
            ->assertRedirect(route('roles.index'));

        $this->assertDatabaseMissing('permissions', [
            'id' => $permission->id,
        ]);
        $this->assertDatabaseMissing('role_has_permissions', [
            'permission_id' => $permission->id,
            'role_id' => $role->id,
        ]);
    }

    public function test_users_without_permission_cannot_update_or_delete_permissions(): void
    {
        $permission = Permission::create([
            'name' => 'viajes.prueba',
            'guard_name' => 'web',
        ]);
        $user = User::query()->where('email', 'demo@example.com')->firstOrFail();

        $this->actingAs($user)
            ->put(route('permisos.update', $permission), [
                'name' => 'viajes.aprobar',
            ])
            ->assertForbidden();

        $this->actingAs($user)
            ->delete(route('permisos.destroy', $permission))
            ->assertForbidden();

        $this->assertDatabaseHas('permissions', [
            'id' => $permission->id,
            'name' => 'viajes.prueba',
        ]);
    }

    public function test_admins_can_delete_other_roles(): void
    {
        $role = Role::create(['name' => 'temporal', 'guard_name' => 'web']);

        $this->actingAs($this->admin)
            ->delete(route('roles.destroy', $role))
            ->assertRedirect(route('roles.index'));

        $this->assertModelMissing($role);
    }
}
