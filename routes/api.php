<?php

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\EntregaController;
use App\Http\Controllers\Api\PedidoController;
use App\Http\Controllers\Api\ViajeController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API Routes
|--------------------------------------------------------------------------
|
| Rutas consumidas por la aplicación móvil de Mandados Paria.
| La autenticación se realiza con tokens de Laravel Sanctum.
|
*/

Route::prefix('auth')->group(function () {
    Route::post('register', [AuthController::class, 'register'])->middleware('throttle:10,1');
    Route::post('login', [AuthController::class, 'login'])->middleware('throttle:10,1');

    Route::middleware('auth:sanctum')->group(function () {
        Route::post('logout', [AuthController::class, 'logout']);
        Route::get('me', [AuthController::class, 'me']);
        Route::post('profile', [AuthController::class, 'updateProfile']);
    });
});

/*
 * Pedidos: cualquier usuario autenticado puede gestionar pedidos.
 * El controlador limita los clientes a sus propios registros.
 */
Route::middleware('auth:sanctum')->group(function () {
    Route::get('pedidos/options', [PedidoController::class, 'options']);
    Route::apiResource('pedidos', PedidoController::class)
        ->only([
            'index',
            'store',
            'show',
            'update',
            'destroy',
        ])
        ->names('api.pedidos');
});

/*
 * Viajes: Colector gestiona todo; conductor solo consulta sus viajes asignados.
 * Los clientes autenticados reciben 403 aunque conozcan la URL.
 */
Route::middleware(['auth:sanctum', 'module_access'])->group(function () {
    Route::get('viajes/options', [ViajeController::class, 'options']);
    Route::get('viajes/{viaje}/entrega/options', [EntregaController::class, 'options'])
        ->name('api.viajes.entrega.options');
    Route::post('viajes/{viaje}/pedidos/{pedido}/entrega', [EntregaController::class, 'store'])
        ->name('api.viajes.entrega.store');
    Route::get('viajes/{viaje}/pedidos-disponibles', [ViajeController::class, 'availablePedidos'])
        ->name('api.viajes.pedidos-disponibles');
    Route::post('viajes/{viaje}/pedidos', [ViajeController::class, 'addPedidos'])
        ->name('api.viajes.pedidos.add');
    Route::patch('viajes/{viaje}/estado', [ViajeController::class, 'updateEstado'])
        ->name('api.viajes.estado');
    Route::apiResource('viajes', ViajeController::class)
        ->only([
            'index',
            'store',
            'show',
            'update',
            'destroy',
        ])
        ->names('api.viajes');
});

Route::get('/health', fn () => response()->json([
    'status' => 'ok',
    'app' => config('app.name'),
]));
