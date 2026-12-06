<?php

use App\Http\Controllers\Auth\AuthenticatedSessionController;
use App\Http\Controllers\MetodoPagoController;
use App\Http\Controllers\PedidoController;
use App\Http\Controllers\PerfilController;
use App\Http\Controllers\RolController;
use App\Http\Controllers\TasaCambioController;
use App\Http\Controllers\UsuarioController;
use App\Http\Controllers\ViajeController;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

Route::get('/', [AuthenticatedSessionController::class, 'create']);

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('/dashboard', function (Request $request) {
        $user = $request->user();

        return Inertia::render('Dashboard', [
            'stats' => [
                'users' => $user->can('users.view') ? User::count() : null,
                'roles' => $user->can('roles.view') ? Role::count() : null,
                'permissions' => $user->can('roles.view') ? Permission::count() : null,
            ],
            'roles' => $user->getRoleNames(),
            'permissionsCount' => $user->getAllPermissions()->count(),
        ]);
    })->name('dashboard');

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
