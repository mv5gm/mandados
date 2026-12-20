<?php

namespace App\Http\Controllers\Api;

use App\Actions\SanitizarImagen;
use App\Http\Controllers\Controller;
use App\Models\MensajePedido;
use App\Models\Pedido;
use App\Models\User;
use App\Notifications\MensajePedidoRecibido;
use App\Support\Roles;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class PedidoChatController extends Controller
{
    public function index(Request $request, Pedido $pedido): JsonResponse
    {
        $this->ensurePuedeParticipar($request, $pedido);

        $mensajes = $pedido->mensajes()
            ->with('user:id,name,foto_perfil')
            ->orderBy('id')
            ->limit(200)
            ->get()
            ->map(fn (MensajePedido $mensaje): array => $this->payload($mensaje, $request->user()))
            ->values()
            ->all();

        return response()->json(['mensajes' => $mensajes]);
    }

    public function store(Request $request, Pedido $pedido): JsonResponse
    {
        $this->ensurePuedeParticipar($request, $pedido);

        $validated = $request->validate([
            'mensaje' => ['nullable', 'string', 'max:1000'],
            'imagen' => ['nullable', 'file', 'image', 'max:5120'],
        ], [
            'mensaje.max' => 'El mensaje no puede superar los 1000 caracteres.',
            'imagen.image' => 'La imagen debe ser un archivo de imagen válido.',
            'imagen.file' => 'La imagen debe ser un archivo válido.',
            'imagen.max' => 'La imagen debe pesar menos de 5 MB.',
        ]);

        $texto = $this->texto($validated['mensaje'] ?? null);
        $imagen = $request->file('imagen');

        if ($texto === null && $imagen === null) {
            throw ValidationException::withMessages([
                'mensaje' => 'Escribe un mensaje o selecciona una imagen.',
            ]);
        }

        $imagenPath = null;
        if ($imagen !== null) {
            $imagenPath = app(SanitizarImagen::class)->guardar($imagen, 'uploads/chat-pedidos/'.$pedido->id, 'imagen');
        }

        $mensaje = MensajePedido::query()->create([
            'pedido_id' => $pedido->id,
            'user_id' => $request->user()->id,
            'mensaje' => $texto,
            'imagen_path' => $imagenPath,
        ]);
        $mensaje->load('user:id,name,foto_perfil');

        $this->notificarDestinatario($pedido, $mensaje, $request->user());

        return response()->json([
            'message' => 'Mensaje enviado.',
            'mensaje' => $this->payload($mensaje, $request->user()),
        ], 201);
    }

    private function ensurePuedeParticipar(Request $request, Pedido $pedido): void
    {
        $user = $request->user();

        if ($this->esClienteDueno($user, $pedido)) {
            return;
        }

        if ($this->esConductorAsignado($user, $pedido)) {
            return;
        }

        abort(403, 'No tienes acceso al chat de este pedido.');
    }

    private function esClienteDueno(?User $user, Pedido $pedido): bool
    {
        return $user !== null && Roles::isCliente($user) && (int) $pedido->cliente_id === (int) $user->id;
    }

    private function esConductorAsignado(?User $user, Pedido $pedido): bool
    {
        $conductorId = Roles::conductorId($user);
        if ($user === null || $conductorId === null) {
            return false;
        }

        $pedido->loadMissing('viaje');

        return (int) ($pedido->viaje?->conductor_id ?? 0) === (int) $conductorId;
    }

    private function notificarDestinatario(Pedido $pedido, MensajePedido $mensaje, User $remitente): void
    {
        $pedido->loadMissing(['cliente', 'viaje.conductor.user']);

        $cliente = $pedido->cliente;
        $conductorUser = $pedido->viaje?->conductor?->user;

        $destinatario = null;
        if ((int) $remitente->id === (int) ($cliente?->id ?? 0)) {
            $destinatario = $conductorUser;
        } elseif ((int) $remitente->id === (int) ($conductorUser?->id ?? 0)) {
            $destinatario = $cliente;
        }

        if (! $destinatario instanceof User || (int) $destinatario->id === (int) $remitente->id) {
            return;
        }

        $destinatario->notify(new MensajePedidoRecibido($pedido, $mensaje, $remitente));
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(MensajePedido $mensaje, ?User $viewer): array
    {
        $user = $mensaje->relationLoaded('user') ? $mensaje->user : null;

        return [
            'id' => $mensaje->id,
            'pedido_id' => $mensaje->pedido_id,
            'user_id' => $mensaje->user_id,
            'user_name' => $user?->name,
            'user_foto_url' => $user?->foto_perfil_url,
            'es_mio' => $viewer !== null && (int) $viewer->id === (int) $mensaje->user_id,
            'mensaje' => $mensaje->mensaje,
            'imagen_url' => $mensaje->imagen_url,
            'created_at' => $mensaje->created_at?->toIso8601String(),
        ];
    }

    private function texto(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $value = trim($value);

        return $value === '' ? null : $value;
    }
}
