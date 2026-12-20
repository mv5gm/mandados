<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class RolesAndPermissionsSeeder extends Seeder
{
    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $permissions = [
            // Usuarios y roles (admin legado)
            'usuarios.ver',
            'usuarios.crear',
            'usuarios.editar',
            'usuarios.eliminar',
            'roles.ver',
            'roles.crear',
            'roles.editar',
            'roles.eliminar',

            // Mod. Conductores
            'conductores.ver',
            'conductores.crear',
            'conductores.editar',
            'conductores.eliminar',
            'conductores.aprobar',
            'conductores.suspender',
            'conductores.pagar',

            // Mod. Clientes
            'pedidos.ver',
            'pedidos.crear',
            'pedidos.editar',
            'pedidos.eliminar',
            'pedidos.validar',
            'pedidos.asignar',

            // Pagos
            'pagos.ver',
            'pagos.verificar',
            'pagos.rechazar',
            'pagos.reembolsar',

            // Billeteras
            'billeteras.ver',
            'billeteras.ajustar',
            'billeteras.retirar',

            // Logística: viajes
            'viajes.ver',
            'viajes.crear',
            'viajes.editar',
            'viajes.eliminar',

            // Administración y parámetros
            'configuracion.ver',
            'configuracion.editar',
            'tasas_cambio.ver',
            'tasas_cambio.crear',
            'tasas_cambio.editar',
            'tasas_cambio.eliminar',

            // Finanzas: ingresos, otros ingresos y gastos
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

            // Reportes y calificaciones
            'reportes.ver',
            'reportes.exportar',
            'calificaciones.ver',
        ];

        foreach ($permissions as $permission) {
            Permission::findOrCreate($permission, 'web');
        }

        $adminRole = Role::findOrCreate('admin', 'web');
        $adminRole->syncPermissions($permissions);

        // Rol básico de sistema (se mantiene para compatibilidad con auth legada)
        $userRole = Role::findOrCreate('usuario', 'web');
        $userRole->syncPermissions([]);

        // Perfiles del nuevo documento tecnico
        $clientRole = Role::findOrCreate('cliente', 'web');
        $clientRole->syncPermissions([
            'pedidos.ver',
            'pedidos.crear',
            'pedidos.editar',
            'pedidos.eliminar',
            'pagos.ver',
            'pagos.ver',
        ]);

        $driverRole = Role::findOrCreate('conductor', 'web');
        $driverRole->syncPermissions([
            'pedidos.ver',
            'pedidos.editar',
            'pagos.ver',
            'billeteras.ver',
            'viajes.ver',
        ]);

        // Colector: acceso completo a los módulos de pedidos y viajes
        $collectorRole = Role::findOrCreate('Colector', 'web');
        $collectorRole->syncPermissions([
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
        ]);

        // Finanzas: gestión de ingresos, otros ingresos, gastos, pagos y reportes
        $financeRole = Role::findOrCreate('finanzas', 'web');
        $financeRole->syncPermissions([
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
            'pagos.rechazar',
            'pagos.reembolsar',
            'billeteras.ver',
            'billeteras.ajustar',
            'billeteras.retirar',
            'conductores.pagar',
            'reportes.ver',
            'reportes.exportar',
            'tasas_cambio.ver',
        ]);

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
}
