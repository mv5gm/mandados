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
use App\Http\Controllers\RolController;
use App\Http\Controllers\TasaCambioController;
use App\Http\Controllers\UsuarioController;
use App\Http\Controllers\ViajeController;
use Illuminate\Support\Facades\Route;

Route::get('/', [AuthenticatedSessionController::class, 'create']);

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('/dashboard', DashboardController::class)->name('dashboard');

    Route::get('users', [UsuarioController::class, 'index'])
        ->middleware('permission:users.view')
        ->name('users.index');
    Route::post('users', [UsuarioController::class, 'store'])
        ->middleware('permission:users.create')
        ->name('users.store');
    Route::put('users/{user}', [UsuarioController::class, 'update'])
        ->middleware('permission:users.update')
        ->name('users.update');
    Route::delete('users/{user}', [UsuarioController::class, 'destroy'])
        ->middleware('permission:users.delete')
        ->name('users.destroy');

    Route::get('conductores', [ConductorController::class, 'index'])
        ->middleware('permission:drivers.view')
        ->name('conductores.index');
    Route::post('conductores/{conductor}/aprobar', [ConductorController::class, 'aprobar'])
        ->middleware('permission:drivers.approve')
        ->name('conductores.aprobar');
    Route::post('conductores/{conductor}/rechazar', [ConductorController::class, 'rechazar'])
        ->middleware('permission:drivers.approve')
        ->name('conductores.rechazar');

    Route::get('pedidos', [PedidoController::class, 'index'])
        ->middleware('permission:orders.view')
        ->name('orders.index');
    Route::post('pedidos', [PedidoController::class, 'store'])
        ->middleware('permission:orders.create')
        ->name('orders.store');
    Route::put('pedidos/{order}', [PedidoController::class, 'update'])
        ->middleware('permission:orders.update')
        ->name('orders.update');
    Route::delete('pedidos/{order}', [PedidoController::class, 'destroy'])
        ->middleware('permission:orders.delete')
        ->name('orders.destroy');

    Route::get('viajes', [ViajeController::class, 'index'])
        ->middleware('permission:batches.view')
        ->name('viajes.index');
    Route::post('viajes', [ViajeController::class, 'store'])
        ->middleware('permission:batches.assign')
        ->name('viajes.store');
    Route::put('viajes/{viaje}', [ViajeController::class, 'update'])
        ->middleware('permission:batches.assign')
        ->name('viajes.update');
    Route::delete('viajes/{viaje}', [ViajeController::class, 'destroy'])
        ->middleware('permission:batches.assign')
        ->name('viajes.destroy');

    Route::get('ingresos', [IngresoController::class, 'index'])
        ->middleware('role:admin')
        ->name('ingresos.index');
    Route::post('ingresos', [IngresoController::class, 'store'])
        ->middleware('role:admin')
        ->name('ingresos.store');
    Route::put('ingresos/{ingreso}', [IngresoController::class, 'update'])
        ->middleware('role:admin')
        ->name('ingresos.update');
    Route::delete('ingresos/{ingreso}', [IngresoController::class, 'destroy'])
        ->middleware('role:admin')
        ->name('ingresos.destroy');

    Route::get('otros-ingresos', [OtroIngresoController::class, 'index'])
        ->middleware('role:admin')
        ->name('otros-ingresos.index');
    Route::post('otros-ingresos', [OtroIngresoController::class, 'store'])
        ->middleware('role:admin')
        ->name('otros-ingresos.store');
    Route::put('otros-ingresos/{otros_ingreso}', [OtroIngresoController::class, 'update'])
        ->middleware('role:admin')
        ->name('otros-ingresos.update');
    Route::delete('otros-ingresos/{otros_ingreso}', [OtroIngresoController::class, 'destroy'])
        ->middleware('role:admin')
        ->name('otros-ingresos.destroy');

    Route::get('gastos', [GastoController::class, 'index'])
        ->middleware('role:admin')
        ->name('gastos.index');
    Route::post('gastos', [GastoController::class, 'store'])
        ->middleware('role:admin')
        ->name('gastos.store');
    Route::put('gastos/{gasto}', [GastoController::class, 'update'])
        ->middleware('role:admin')
        ->name('gastos.update');
    Route::delete('gastos/{gasto}', [GastoController::class, 'destroy'])
        ->middleware('role:admin')
        ->name('gastos.destroy');

    Route::get('roles', [RolController::class, 'index'])
        ->middleware('permission:roles.view')
        ->name('roles.index');
    Route::post('roles', [RolController::class, 'store'])
        ->middleware('permission:roles.create')
        ->name('roles.store');
    Route::put('roles/{role}', [RolController::class, 'update'])
        ->middleware('permission:roles.update')
        ->name('roles.update');
    Route::delete('roles/{role}', [RolController::class, 'destroy'])
        ->middleware('permission:roles.delete')
        ->name('roles.destroy');

    Route::get('tasas-cambio', [TasaCambioController::class, 'index'])
        ->middleware('role:admin')
        ->name('tasas-cambio.index');
    Route::post('tasas-cambio', [TasaCambioController::class, 'store'])
        ->middleware('role:admin')
        ->name('tasas-cambio.store');
    Route::put('tasas-cambio/{tasa}', [TasaCambioController::class, 'update'])
        ->middleware('role:admin')
        ->name('tasas-cambio.update');
    Route::delete('tasas-cambio/{tasa}', [TasaCambioController::class, 'destroy'])
        ->middleware('role:admin')
        ->name('tasas-cambio.destroy');

    Route::get('metodos-pago', [MetodoPagoController::class, 'index'])
        ->middleware('role:admin')
        ->name('metodos-pago.index');
    Route::post('metodos-pago', [MetodoPagoController::class, 'store'])
        ->middleware('role:admin')
        ->name('metodos-pago.store');
    Route::put('metodos-pago/{metodo}', [MetodoPagoController::class, 'update'])
        ->middleware('role:admin')
        ->name('metodos-pago.update');
    Route::delete('metodos-pago/{metodo}', [MetodoPagoController::class, 'destroy'])
        ->middleware('role:admin')
        ->name('metodos-pago.destroy');
});

Route::middleware('auth')->group(function () {
    Route::get('/profile', [PerfilController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [PerfilController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [PerfilController::class, 'destroy'])->name('profile.destroy');
});

require __DIR__.'/auth.php';
