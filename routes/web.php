<?php

use App\Http\Controllers\Auth\AuthenticatedSessionController;
use App\Http\Controllers\ConductorController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\GastoController;
use App\Http\Controllers\IngresoController;
use App\Http\Controllers\MetodoPagoController;
use App\Http\Controllers\OtroIngresoController;
use App\Http\Controllers\PedidoController;
use App\Http\Controllers\PerfilController;
use App\Http\Controllers\PermisoController;
use App\Http\Controllers\RolController;
use App\Http\Controllers\TasaCambioController;
use App\Http\Controllers\UsuarioController;
use App\Http\Controllers\ViajeController;
use Illuminate\Support\Facades\Route;

Route::get('/', [AuthenticatedSessionController::class, 'create']);

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('/dashboard', DashboardController::class)->name('dashboard');

    Route::get('users', [UsuarioController::class, 'index'])
        ->middleware('permission:usuarios.ver')
        ->name('users.index');
    Route::post('users', [UsuarioController::class, 'store'])
        ->middleware('permission:usuarios.crear')
        ->name('users.store');
    Route::put('users/{user}', [UsuarioController::class, 'update'])
        ->middleware('permission:usuarios.editar')
        ->name('users.update');
    Route::delete('users/{user}', [UsuarioController::class, 'destroy'])
        ->middleware('permission:usuarios.eliminar')
        ->name('users.destroy');

    Route::get('conductores', [ConductorController::class, 'index'])
        ->middleware('permission:conductores.ver')
        ->name('conductores.index');
    Route::post('conductores/{conductor}/aprobar', [ConductorController::class, 'aprobar'])
        ->middleware('permission:conductores.aprobar')
        ->name('conductores.aprobar');
    Route::post('conductores/{conductor}/rechazar', [ConductorController::class, 'rechazar'])
        ->middleware('permission:conductores.aprobar')
        ->name('conductores.rechazar');

    Route::get('pedidos', [PedidoController::class, 'index'])
        ->middleware('permission:pedidos.ver')
        ->name('orders.index');
    Route::get('pedidos/papelera', [PedidoController::class, 'trash'])
        ->middleware('permission:pedidos.ver')
        ->name('orders.trash');
    Route::post('pedidos', [PedidoController::class, 'store'])
        ->middleware('permission:pedidos.crear')
        ->name('orders.store');
    Route::put('pedidos/{order}', [PedidoController::class, 'update'])
        ->middleware('permission:pedidos.editar')
        ->name('orders.update');
    Route::delete('pedidos/{order}', [PedidoController::class, 'destroy'])
        ->middleware('permission:pedidos.eliminar')
        ->name('orders.destroy');
    Route::post('pedidos/{order}/restaurar', [PedidoController::class, 'restore'])
        ->middleware('permission:pedidos.editar')
        ->withTrashed()
        ->name('orders.restore');
    Route::delete('pedidos/{order}/eliminar-permanente', [PedidoController::class, 'forceDestroy'])
        ->middleware('permission:pedidos.eliminar')
        ->withTrashed()
        ->name('orders.force-destroy');
    Route::get('pedidos/{order}/carta-autorizacion', [PedidoController::class, 'cartaAutorizacion'])
        ->middleware('permission:pedidos.ver')
        ->name('orders.carta-autorizacion');

    Route::get('viajes', [ViajeController::class, 'index'])
        ->middleware('permission:viajes.ver')
        ->name('viajes.index');
    Route::get('viajes/papelera', [ViajeController::class, 'trash'])
        ->middleware('permission:viajes.ver')
        ->name('viajes.trash');
    Route::post('viajes', [ViajeController::class, 'store'])
        ->middleware('permission:viajes.crear')
        ->name('viajes.store');
    Route::put('viajes/{viaje}', [ViajeController::class, 'update'])
        ->middleware('permission:viajes.editar')
        ->name('viajes.update');
    Route::delete('viajes/{viaje}', [ViajeController::class, 'destroy'])
        ->middleware('permission:viajes.eliminar')
        ->name('viajes.destroy');
    Route::post('viajes/{viaje}/restaurar', [ViajeController::class, 'restore'])
        ->middleware('permission:viajes.editar')
        ->withTrashed()
        ->name('viajes.restore');
    Route::delete('viajes/{viaje}/eliminar-permanente', [ViajeController::class, 'forceDestroy'])
        ->middleware('permission:viajes.eliminar')
        ->withTrashed()
        ->name('viajes.force-destroy');
    Route::get('viajes/{viaje}/carta-autorizacion', [ViajeController::class, 'cartaAutorizacion'])
        ->middleware('permission:viajes.ver')
        ->name('viajes.carta-autorizacion');
    Route::post('viajes/{viaje}/desvincular-pedidos', [ViajeController::class, 'desvincularPedidos'])
        ->middleware('permission:viajes.editar')
        ->name('viajes.desvincular-pedidos');
    Route::post('viajes/{viaje}/pedidos/{pedido}/desvincular', [ViajeController::class, 'desvincularPedido'])
        ->middleware('permission:viajes.editar')
        ->name('viajes.desvincular-pedido');

    Route::get('ingresos', [IngresoController::class, 'index'])
        ->middleware('permission:ingresos.ver')
        ->name('ingresos.index');
    Route::post('ingresos', [IngresoController::class, 'store'])
        ->middleware('permission:ingresos.crear')
        ->name('ingresos.store');
    Route::put('ingresos/{ingreso}', [IngresoController::class, 'update'])
        ->middleware('permission:ingresos.editar')
        ->name('ingresos.update');
    Route::delete('ingresos/{ingreso}', [IngresoController::class, 'destroy'])
        ->middleware('permission:ingresos.eliminar')
        ->name('ingresos.destroy');

    Route::get('otros-ingresos', [OtroIngresoController::class, 'index'])
        ->middleware('permission:otros_ingresos.ver')
        ->name('otros-ingresos.index');
    Route::post('otros-ingresos', [OtroIngresoController::class, 'store'])
        ->middleware('permission:otros_ingresos.crear')
        ->name('otros-ingresos.store');
    Route::put('otros-ingresos/{otros_ingreso}', [OtroIngresoController::class, 'update'])
        ->middleware('permission:otros_ingresos.editar')
        ->name('otros-ingresos.update');
    Route::delete('otros-ingresos/{otros_ingreso}', [OtroIngresoController::class, 'destroy'])
        ->middleware('permission:otros_ingresos.eliminar')
        ->name('otros-ingresos.destroy');

    Route::get('gastos', [GastoController::class, 'index'])
        ->middleware('permission:gastos.ver')
        ->name('gastos.index');
    Route::post('gastos', [GastoController::class, 'store'])
        ->middleware('permission:gastos.crear')
        ->name('gastos.store');
    Route::put('gastos/{gasto}', [GastoController::class, 'update'])
        ->middleware('permission:gastos.editar')
        ->name('gastos.update');
    Route::delete('gastos/{gasto}', [GastoController::class, 'destroy'])
        ->middleware('permission:gastos.eliminar')
        ->name('gastos.destroy');

    Route::get('roles', [RolController::class, 'index'])
        ->middleware('permission:roles.ver')
        ->name('roles.index');
    Route::post('roles', [RolController::class, 'store'])
        ->middleware('permission:roles.crear')
        ->name('roles.store');
    Route::put('roles/{role}', [RolController::class, 'update'])
        ->middleware('permission:roles.editar')
        ->name('roles.update');
    Route::delete('roles/{role}', [RolController::class, 'destroy'])
        ->middleware('permission:roles.eliminar')
        ->name('roles.destroy');

    Route::post('permisos', [PermisoController::class, 'store'])
        ->middleware('permission:roles.crear')
        ->name('permisos.store');
    Route::put('permisos/{permission}', [PermisoController::class, 'update'])
        ->middleware('permission:roles.editar')
        ->name('permisos.update');
    Route::delete('permisos/{permission}', [PermisoController::class, 'destroy'])
        ->middleware('permission:roles.eliminar')
        ->name('permisos.destroy');

    Route::get('tasas-cambio', [TasaCambioController::class, 'index'])
        ->middleware('permission:tasas_cambio.ver')
        ->name('tasas-cambio.index');
    Route::post('tasas-cambio', [TasaCambioController::class, 'store'])
        ->middleware('permission:tasas_cambio.crear')
        ->name('tasas-cambio.store');
    Route::put('tasas-cambio/{tasa}', [TasaCambioController::class, 'update'])
        ->middleware('permission:tasas_cambio.editar')
        ->name('tasas-cambio.update');
    Route::delete('tasas-cambio/{tasa}', [TasaCambioController::class, 'destroy'])
        ->middleware('permission:tasas_cambio.eliminar')
        ->name('tasas-cambio.destroy');

    Route::get('metodos-pago', [MetodoPagoController::class, 'index'])
        ->middleware('role:admin')
        ->name('metodos-pago.index');
    Route::get('metodos-pago/papelera', [MetodoPagoController::class, 'trash'])
        ->middleware('role:admin')
        ->name('metodos-pago.trash');
    Route::post('metodos-pago', [MetodoPagoController::class, 'store'])
        ->middleware('role:admin')
        ->name('metodos-pago.store');
    Route::put('metodos-pago/{metodo}', [MetodoPagoController::class, 'update'])
        ->middleware('role:admin')
        ->name('metodos-pago.update');
    Route::delete('metodos-pago/{metodo}', [MetodoPagoController::class, 'destroy'])
        ->middleware('role:admin')
        ->name('metodos-pago.destroy');
    Route::post('metodos-pago/{metodo}/restaurar', [MetodoPagoController::class, 'restore'])
        ->middleware('role:admin')
        ->withTrashed()
        ->name('metodos-pago.restore');
    Route::delete('metodos-pago/{metodo}/eliminar-permanente', [MetodoPagoController::class, 'forceDestroy'])
        ->middleware('role:admin')
        ->withTrashed()
        ->name('metodos-pago.force-destroy');
});

Route::middleware('auth')->group(function () {
    Route::get('/profile', [PerfilController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [PerfilController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [PerfilController::class, 'destroy'])->name('profile.destroy');
});

require __DIR__.'/auth.php';
