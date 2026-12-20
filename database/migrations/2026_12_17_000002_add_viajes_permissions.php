<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        $viajesPermissions = [
            'viajes.ver',
            'viajes.crear',
            'viajes.editar',
            'viajes.eliminar',
        ];

        foreach ($viajesPermissions as $permission) {
            $this->ensurePermissionExists($permission);
        }

        $legacyPermissions = [
            'lotes.ver' => ['viajes.ver'],
            'lotes.asignar' => ['viajes.crear', 'viajes.editar', 'viajes.eliminar'],
        ];

        foreach ($legacyPermissions as $legacyName => $newNames) {
            $legacyId = DB::table('permissions')
                ->where('name', $legacyName)
                ->where('guard_name', 'web')
                ->value('id');

            if (! $legacyId) {
                continue;
            }

            foreach ($newNames as $newName) {
                $newId = $this->permissionId($newName);

                $roles = DB::table('role_has_permissions')
                    ->where('permission_id', $legacyId)
                    ->pluck('role_id');

                foreach ($roles as $roleId) {
                    DB::table('role_has_permissions')->insertOrIgnore([
                        'permission_id' => $newId,
                        'role_id' => $roleId,
                    ]);
                }

                $models = DB::table('model_has_permissions')
                    ->where('permission_id', $legacyId)
                    ->get(['model_type', 'model_id']);

                foreach ($models as $model) {
                    DB::table('model_has_permissions')->insertOrIgnore([
                        'permission_id' => $newId,
                        'model_type' => $model->model_type,
                        'model_id' => $model->model_id,
                    ]);
                }
            }

            DB::table('role_has_permissions')->where('permission_id', $legacyId)->delete();
            DB::table('model_has_permissions')->where('permission_id', $legacyId)->delete();
            DB::table('permissions')->where('id', $legacyId)->delete();
        }

        $adminRoleId = DB::table('roles')
            ->where('name', 'admin')
            ->where('guard_name', 'web')
            ->value('id');

        if ($adminRoleId) {
            foreach ($viajesPermissions as $permission) {
                DB::table('role_has_permissions')->insertOrIgnore([
                    'permission_id' => $this->permissionId($permission),
                    'role_id' => $adminRoleId,
                ]);
            }
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        $this->ensurePermissionExists('lotes.ver');
        $this->ensurePermissionExists('lotes.asignar');

        $viajesPermissions = [
            'viajes.ver',
            'viajes.crear',
            'viajes.editar',
            'viajes.eliminar',
        ];

        $legacyNames = [
            'viajes.ver' => 'lotes.ver',
            'viajes.crear' => 'lotes.asignar',
            'viajes.editar' => 'lotes.asignar',
            'viajes.eliminar' => 'lotes.asignar',
        ];

        foreach ($viajesPermissions as $permission) {
            $permissionId = DB::table('permissions')
                ->where('name', $permission)
                ->where('guard_name', 'web')
                ->value('id');

            if (! $permissionId) {
                continue;
            }

            $legacyId = $this->permissionId($legacyNames[$permission]);

            foreach (DB::table('role_has_permissions')->where('permission_id', $permissionId)->pluck('role_id') as $roleId) {
                DB::table('role_has_permissions')->insertOrIgnore([
                    'permission_id' => $legacyId,
                    'role_id' => $roleId,
                ]);
            }

            foreach (DB::table('model_has_permissions')->where('permission_id', $permissionId)->get(['model_type', 'model_id']) as $model) {
                DB::table('model_has_permissions')->insertOrIgnore([
                    'permission_id' => $legacyId,
                    'model_type' => $model->model_type,
                    'model_id' => $model->model_id,
                ]);
            }

            DB::table('role_has_permissions')->where('permission_id', $permissionId)->delete();
            DB::table('model_has_permissions')->where('permission_id', $permissionId)->delete();
            DB::table('permissions')->where('id', $permissionId)->delete();
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    private function ensurePermissionExists(string $name): void
    {
        $exists = DB::table('permissions')
            ->where('name', $name)
            ->where('guard_name', 'web')
            ->exists();

        if ($exists) {
            return;
        }

        DB::table('permissions')->insert([
            'name' => $name,
            'guard_name' => 'web',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function permissionId(string $name): int
    {
        return (int) DB::table('permissions')
            ->where('name', $name)
            ->where('guard_name', 'web')
            ->value('id');
    }
};
