<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\TokenDispositivo;
use App\Services\ExpoPushService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class DispositivoPushController extends Controller
{
    public function store(Request $request, ExpoPushService $expoPush): JsonResponse
    {
        $data = $request->validate([
            'token' => ['required', 'string', 'max:255'],
            'plataforma' => ['nullable', 'string', Rule::in([TokenDispositivo::PLATFORM_ANDROID, TokenDispositivo::PLATFORM_IOS])],
        ], [
            'token.required' => 'El token de notificaciones es obligatorio.',
        ]);

        $token = trim($data['token']);
        if (! $expoPush->isExpoPushToken($token)) {
            return response()->json([
                'message' => 'El token de notificaciones no es válido.',
            ], 422);
        }

        $device = TokenDispositivo::query()->updateOrCreate(
            ['token' => $token],
            [
                'usuario_id' => $request->user()->id,
                'plataforma' => $data['plataforma'] ?? TokenDispositivo::PLATFORM_ANDROID,
            ],
        );

        return response()->json([
            'message' => 'Dispositivo registrado para notificaciones.',
            'dispositivo' => [
                'id' => $device->id,
                'plataforma' => $device->plataforma,
            ],
        ], 201);
    }

    public function destroy(Request $request): JsonResponse
    {
        $data = $request->validate([
            'token' => ['required', 'string', 'max:255'],
        ]);

        TokenDispositivo::query()
            ->where('usuario_id', $request->user()->id)
            ->where('token', trim($data['token']))
            ->delete();

        return response()->json([
            'message' => 'Dispositivo eliminado para notificaciones.',
        ]);
    }
}
