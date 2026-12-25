<?php

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\DispositivoPushController;
use App\Http\Controllers\Api\EntregaController;
use App\Http\Controllers\Api\MetodoPagoController;
use App\Http\Controllers\Api\NotificationController;
use App\Http\Controllers\Api\PagoPedidoController;
use App\Http\Controllers\Api\PedidoChatController;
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

        Route::post('dispositivos-push', [DispositivoPushController::class, 'store']);
        Route::delete('dispositivos-push', [DispositivoPushController::class, 'destroy']);

        Route::get('notificaciones', [NotificationController::class, 'index']);
        Route::patch('notificaciones/leer-todas', [NotificationController::class, 'markAllRead']);
        Route::patch('notificaciones/{notification}/leer', [NotificationController::class, 'markRead']);
    });
});

/*
 * Pedidos: cualquier usuario autenticado puede gestionar pedidos.
 * El controlador limita los clientes a sus propios registros.
 */
Route::middleware('auth:sanctum')->group(function () {
    Route::get('pedidos/options', [PedidoController::class, 'options']);

    Route::get('pedidos/{pedido}/chat', [PedidoChatController::class, 'index'])
        ->name('api.pedidos.chat.index');
    Route::post('pedidos/{pedido}/chat', [PedidoChatController::class, 'store'])
        ->name('api.pedidos.chat.store');
    Route::get('pedidos/{pedido}/pago', [PagoPedidoController::class, 'show'])
        ->name('api.pedidos.pago.show');
    Route::post('pedidos/{pedido}/pagos', [PagoPedidoController::class, 'store'])
        ->name('api.pedidos.pagos.store');
    Route::patch('pedidos/{pedido}/pagos/{pago}/confirmar', [PagoPedidoController::class, 'confirmar'])
        ->name('api.pedidos.pagos.confirmar');
    Route::patch('pedidos/{pedido}/pagos/{pago}/rechazar', [PagoPedidoController::class, 'rechazar'])
        ->name('api.pedidos.pagos.rechazar');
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
    /*
     * Cuentas de cobro del conductor autenticado. El controlador limita todas
     * las operaciones a su propio perfil de conductor.
     */
    Route::get('metodos-pago/options', [MetodoPagoController::class, 'options'])
        ->name('api.metodos-pago.options');
    Route::get('metodos-pago', [MetodoPagoController::class, 'index'])
        ->name('api.metodos-pago.index');
    Route::post('metodos-pago', [MetodoPagoController::class, 'store'])
        ->name('api.metodos-pago.store');
    Route::get('metodos-pago/{metodo}', [MetodoPagoController::class, 'show'])
        ->name('api.metodos-pago.show');
    Route::put('metodos-pago/{metodo}', [MetodoPagoController::class, 'update'])
        ->name('api.metodos-pago.update');
    Route::delete('metodos-pago/{metodo}', [MetodoPagoController::class, 'destroy'])
        ->name('api.metodos-pago.destroy');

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
