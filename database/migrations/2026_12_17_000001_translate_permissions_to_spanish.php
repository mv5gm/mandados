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
        $this->renamePermissions($this->translations());
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        $this->renamePermissions(array_flip($this->translations()));
    }

    /**
     * Rename permissions from English to Spanish.
     *
     * @param  array<string, string>  $mapping
     */
    private function renamePermissions(array $mapping): void
    {
        foreach ($mapping as $from => $to) {
            $permission = DB::table('permissions')
                ->where('name', $from)
                ->where('guard_name', 'web')
                ->first();

            if (! $permission) {
                continue;
            }

            $alreadyExists = DB::table('permissions')
                ->where('name', $to)
                ->where('guard_name', 'web')
                ->exists();

            if ($alreadyExists) {
                DB::table('role_has_permissions')
                    ->where('permission_id', $permission->id)
                    ->get()
                    ->each(function (object $relation) use ($permission, $to): void {
                        $existingPermissionId = DB::table('permissions')
                            ->where('name', $to)
                            ->where('guard_name', 'web')
                            ->value('id');

                        DB::table('role_has_permissions')->updateOrInsert([
                            'permission_id' => $existingPermissionId,
                            'role_id' => $relation->role_id,
                        ]);

                        DB::table('role_has_permissions')
                            ->where('permission_id', $permission->id)
                            ->where('role_id', $relation->role_id)
                            ->delete();
                    });

                DB::table('model_has_permissions')
                    ->where('permission_id', $permission->id)
                    ->get()
                    ->each(function (object $relation) use ($permission, $to): void {
                        $existingPermissionId = DB::table('permissions')
                            ->where('name', $to)
                            ->where('guard_name', 'web')
                            ->value('id');

                        DB::table('model_has_permissions')->updateOrInsert([
                            'permission_id' => $existingPermissionId,
                            'model_type' => $relation->model_type,
                            'model_id' => $relation->model_id,
                        ]);

                        DB::table('model_has_permissions')
                            ->where('permission_id', $permission->id)
                            ->where('model_type', $relation->model_type)
                            ->where('model_id', $relation->model_id)
                            ->delete();
                    });

                DB::table('permissions')->where('id', $permission->id)->delete();
            } else {
                DB::table('permissions')
                    ->where('id', $permission->id)
                    ->update(['name' => $to]);
            }
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    /**
     * @return array<string, string>
     */
    private function translations(): array
    {
        return [
            'users.view' => 'usuarios.ver',
            'users.create' => 'usuarios.crear',
            'users.update' => 'usuarios.editar',
            'users.delete' => 'usuarios.eliminar',

            'roles.view' => 'roles.ver',
            'roles.create' => 'roles.crear',
            'roles.update' => 'roles.editar',
            'roles.delete' => 'roles.eliminar',

            'drivers.view' => 'conductores.ver',
            'drivers.create' => 'conductores.crear',
            'drivers.update' => 'conductores.editar',
            'drivers.delete' => 'conductores.eliminar',
            'drivers.approve' => 'conductores.aprobar',
            'drivers.suspend' => 'conductores.suspender',
            'drivers.payout' => 'conductores.pagar',

            'orders.view' => 'pedidos.ver',
            'orders.create' => 'pedidos.crear',
            'orders.update' => 'pedidos.editar',
            'orders.delete' => 'pedidos.eliminar',
            'orders.validate' => 'pedidos.validar',
            'orders.assign' => 'pedidos.asignar',

            'payments.view' => 'pagos.ver',
            'payments.verify' => 'pagos.verificar',
            'payments.reject' => 'pagos.rechazar',
            'payments.refund' => 'pagos.reembolsar',

            'wallets.view' => 'billeteras.ver',
            'wallets.adjust' => 'billeteras.ajustar',
            'wallets.payout' => 'billeteras.retirar',

            'batches.view' => 'lotes.ver',
            'batches.assign' => 'lotes.asignar',

            'settings.view' => 'configuracion.ver',
            'settings.update' => 'configuracion.editar',

            'exchange_rates.view' => 'tasas_cambio.ver',
            'exchange_rates.create' => 'tasas_cambio.crear',
            'exchange_rates.update' => 'tasas_cambio.editar',
            'exchange_rates.delete' => 'tasas_cambio.eliminar',

            'reports.view' => 'reportes.ver',
            'reports.export' => 'reportes.exportar',

            'ratings.view' => 'calificaciones.ver',
        ];
    }
};
