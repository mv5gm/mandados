<?php

use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    /**
     * Permisos de los módulos financieros que se agregan al catálogo.
     *
     * @var array<int, string>
     */
    private array $modulosFinancieros = [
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
    ];

    /**
     * Permisos adicionales necesarios para administrar las finanzas del sistema.
     *
     * @var array<int, string>
     */
    private array $permisosFinanzas = [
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
    ];

    public function up(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $todos = array_values(array_unique([
            ...$this->modulosFinancieros,
            ...$this->permisosFinanzas,
        ]));

        foreach ($todos as $permiso) {
            Permission::findOrCreate($permiso, 'web');
        }

        $admin = Role::findOrCreate('admin', 'web');
        $admin->givePermissionTo($this->modulosFinancieros);

        $finanzas = Role::findOrCreate('finanzas', 'web');
        $finanzas->syncPermissions($todos);

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        Role::query()->where('name', 'finanzas')->delete();

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
