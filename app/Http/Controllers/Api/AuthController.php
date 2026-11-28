<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Role;

class AuthController extends Controller
{
    /**
     * Register a new client and return an API token.
     */
    public function register(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', 'unique:users,email'],
            'cedula' => ['nullable', 'string', 'max:20', 'unique:users,cedula'],
            'phone' => ['nullable', 'string', 'max:30'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
        ], [
            'name.required' => 'El nombre es obligatorio.',
            'email.required' => 'El correo es obligatorio.',
            'email.email' => 'Ingresa un correo válido.',
            'email.unique' => 'Ya existe una cuenta con este correo.',
            'cedula.unique' => 'Ya existe una cuenta con esta cédula.',
            'password.required' => 'La contraseña es obligatoria.',
            'password.min' => 'La contraseña debe tener al menos 8 caracteres.',
            'password.confirmed' => 'Las contraseñas no coinciden.',
        ]);

        $user = User::create([
            'name' => $data['name'],
            'email' => $data['email'],
            'cedula' => $data['cedula'] ?? null,
            'phone' => $data['phone'] ?? null,
            'password' => $data['password'],
            'status' => User::STATUS_ACTIVE,
        ]);

        $user->forceFill(['email_verified_at' => now()])->save();

        if (Role::where('name', 'cliente')->where('guard_name', 'web')->exists()) {
            $user->assignRole('cliente');
        }

        return $this->tokenResponse($user, $request, 201);
    }

    /**
     * Authenticate a user and return an API token.
     */
    public function login(Request $request): JsonResponse
    {
        $credentials = $request->validate([
            'email' => ['required', 'string', 'email'],
            'password' => ['required', 'string'],
        ], [
            'email.required' => 'El correo es obligatorio.',
            'email.email' => 'Ingresa un correo válido.',
            'password.required' => 'La contraseña es obligatoria.',
        ]);

        $user = User::where('email', $credentials['email'])->first();

        if (! $user || ! Hash::check($credentials['password'], $user->password)) {
            throw ValidationException::withMessages([
                'email' => ['El correo o la contraseña son incorrectos.'],
            ]);
        }

        if ($user->status === User::STATUS_SUSPENDED || $user->status === User::STATUS_BLOCKED) {
            return response()->json([
                'message' => 'Tu cuenta está suspendida. Contacta al equipo de soporte.',
            ], 403);
        }

        return $this->tokenResponse($user, $request);
    }

    /**
     * Revoke the token used for the current request.
     */
    public function logout(Request $request): JsonResponse
    {
        $request->user()->currentAccessToken()?->delete();

        return response()->json(['message' => 'Sesión cerrada correctamente.']);
    }

    /**
     * Return the authenticated user profile.
     */
    public function me(Request $request): JsonResponse
    {
        return response()->json([
            'user' => $this->userPayload($request->user()),
        ]);
    }

    private function tokenResponse(User $user, Request $request, int $status = 200): JsonResponse
    {
        $device = $request->input('device_name', 'mandados-mobile');
        $token = $user->createToken($device)->plainTextToken;

        return response()->json([
            'message' => $status === 201 ? 'Cuenta creada correctamente.' : 'Inicio de sesión exitoso.',
            'token' => $token,
            'token_type' => 'Bearer',
            'user' => $this->userPayload($user),
        ], $status);
    }

    /**
     * @return array<string, mixed>
     */
    private function userPayload(User $user): array
    {
        return [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'cedula' => $user->cedula,
            'phone' => $user->phone,
            'status' => $user->status,
            'roles' => $user->getRoleNames(),
            'created_at' => $user->created_at,
        ];
    }
}
