<?php

namespace App\Http\Controllers\Api;

use App\Actions\ActualizarFotoPerfil;
use App\Actions\RegistrarCuenta;
use App\Http\Controllers\Controller;
use App\Models\DocumentoConductor;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    /**
     * Documentos que debe cargar un conductor al registrarse.
     *
     * @var array<int, string>
     */
    private const DOCUMENTOS_CONDUCTOR = [
        DocumentoConductor::TIPO_RIF,
        DocumentoConductor::TIPO_ANTECEDENTES_PENALES,
        DocumentoConductor::TIPO_LICENCIA,
        DocumentoConductor::TIPO_CERTIFICADO_MEDICO,
        DocumentoConductor::TIPO_REGISTRO_VEHICULO,
        DocumentoConductor::TIPO_POLIZA_SEGURO,
        DocumentoConductor::TIPO_FOTO_VEHICULO,
    ];

    /**
     * Register a new client or driver with their personal data, photos,
     * signature, address and (for drivers) documents.
     */
    public function register(Request $request): JsonResponse
    {
        $rules = [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', 'unique:users,email'],
            'cedula' => ['required', 'string', 'max:20', 'unique:users,cedula'],
            'phone' => ['required', 'string', 'max:30'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
            'role' => ['required', 'in:cliente,conductor'],

            // Datos gráficos: selfie, cédula y firma dibujada (data URL).
            'foto_perfil' => ['required', 'file', 'image', 'max:5120'],
            'cedula_foto' => ['required', 'file', 'image', 'max:5120'],
            'firma_base64' => ['required', 'string', 'max:4000000'],

            // Dirección que se usará en las entregas.
            'sector' => ['required', 'string', 'max:120'],
            'calle' => ['nullable', 'string', 'max:160'],
            'referencia' => ['nullable', 'string', 'max:1000'],
            'lat' => ['required', 'numeric', 'between:-90,90'],
            'lon' => ['required', 'numeric', 'between:-180,180'],

            'acepta_terminos' => ['required', 'accepted'],

            // Solo conductores: datos del vehículo y documentos.
            'placa' => ['required_if:role,conductor', 'nullable', 'string', 'max:20', 'unique:conductores,placa'],
            'marca' => ['required_if:role,conductor', 'nullable', 'string', 'max:60'],
            'modelo' => ['required_if:role,conductor', 'nullable', 'string', 'max:60'],
            'color' => ['required_if:role,conductor', 'nullable', 'string', 'max:40'],
        ];

        foreach (self::DOCUMENTOS_CONDUCTOR as $documento) {
            $rules[$documento] = ['required_if:role,conductor', 'nullable', 'file', 'image', 'max:5120'];
        }

        $mensajes = [
            'name.required' => 'El nombre es obligatorio.',
            'email.required' => 'El correo es obligatorio.',
            'email.email' => 'Ingresa un correo válido.',
            'email.unique' => 'Ya existe una cuenta con este correo.',
            'cedula.required' => 'La cédula es obligatoria.',
            'cedula.unique' => 'Ya existe una cuenta con esta cédula.',
            'phone.required' => 'El teléfono es obligatorio.',
            'password.required' => 'La contraseña es obligatoria.',
            'password.min' => 'La contraseña debe tener al menos 8 caracteres.',
            'password.confirmed' => 'Las contraseñas no coinciden.',
            'role.required' => 'Selecciona cómo vas a usar la aplicación.',
            'role.in' => 'Selecciona un tipo de cuenta válido.',
            'foto_perfil.required' => 'La selfie de perfil es obligatoria.',
            'foto_perfil.image' => 'La selfie debe ser una imagen válida.',
            'foto_perfil.file' => 'La selfie debe ser un archivo válido.',
            'cedula_foto.required' => 'La foto de la cédula es obligatoria.',
            'cedula_foto.image' => 'La foto de la cédula debe ser una imagen válida.',
            'cedula_foto.file' => 'La foto de la cédula debe ser un archivo válido.',
            'firma_base64.required' => 'La firma digital es obligatoria.',
            'firma_base64.max' => 'La firma digital es demasiado grande.',
            'sector.required' => 'El sector es obligatorio.',
            'lat.required' => 'Marca tu ubicación en el mapa.',
            'lat.numeric' => 'La latitud no es válida.',
            'lat.between' => 'La latitud no es válida.',
            'lon.required' => 'Marca tu ubicación en el mapa.',
            'lon.numeric' => 'La longitud no es válida.',
            'lon.between' => 'La longitud no es válida.',
            'acepta_terminos.required' => 'Debes aceptar los términos y condiciones.',
            'acepta_terminos.accepted' => 'Debes aceptar los términos y condiciones.',
            'placa.required_if' => 'La placa del vehículo es obligatoria.',
            'placa.unique' => 'Ya existe un conductor registrado con esta placa.',
            'marca.required_if' => 'La marca del vehículo es obligatoria.',
            'modelo.required_if' => 'El modelo del vehículo es obligatorio.',
            'color.required_if' => 'El color del vehículo es obligatorio.',
            'foto_perfil.max' => 'La selfie debe pesar menos de 5 MB.',
            'cedula_foto.max' => 'La foto de la cédula debe pesar menos de 5 MB.',
        ];

        foreach (self::DOCUMENTOS_CONDUCTOR as $documento) {
            $mensajes[$documento.'.max'] = 'Cada documento debe pesar menos de 5 MB.';
        }

        $data = $request->validate($rules, $mensajes);

        $documentos = [];

        foreach (self::DOCUMENTOS_CONDUCTOR as $documento) {
            if ($request->hasFile($documento)) {
                $documentos[$documento] = $request->file($documento);
            }
        }

        $user = app(RegistrarCuenta::class)->handle(
            $data,
            $request->file('foto_perfil'),
            $request->file('cedula_foto'),
            $data['firma_base64'],
            $documentos,
        );

        return $this->tokenResponse($user->fresh(), $request, 201);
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

    /**
     * Update the authenticated user's profile and optional profile photo.
     */
    public function updateProfile(Request $request): JsonResponse
    {
        $user = $request->user();

        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', Rule::unique('users', 'email')->ignore($user->id)],
            'cedula' => ['nullable', 'string', 'max:20', Rule::unique('users', 'cedula')->ignore($user->id)],
            'phone' => ['nullable', 'string', 'max:30'],
            'password' => ['nullable', 'string', 'min:8', 'confirmed'],
            // Validamos el tipo de archivo; el tamaño se sanea (redimensiona/comprime) al guardar.
            'foto_perfil' => ['nullable', 'file', 'image', 'max:5120'],
            'remove_foto_perfil' => ['nullable', 'boolean'],
        ], [
            'name.required' => 'El nombre es obligatorio.',
            'email.required' => 'El correo es obligatorio.',
            'email.email' => 'Ingresa un correo válido.',
            'email.unique' => 'Ya existe una cuenta con este correo.',
            'cedula.unique' => 'Ya existe una cuenta con esta cédula.',
            'password.min' => 'La contraseña debe tener al menos 8 caracteres.',
            'password.confirmed' => 'Las contraseñas no coinciden.',
            'foto_perfil.image' => 'La foto de perfil debe ser una imagen válida.',
            'foto_perfil.file' => 'La foto de perfil debe ser un archivo válido.',
            'foto_perfil.max' => 'La foto de perfil debe pesar menos de 5 MB.',
        ]);

        $user->name = $data['name'];
        $user->email = $data['email'];
        $cedula = $data['cedula'] ?? null;
        $phone = $data['phone'] ?? null;
        $user->cedula = $cedula === '' ? null : $cedula;
        $user->phone = $phone === '' ? null : $phone;

        if (! empty($data['password'])) {
            $user->password = $data['password'];
        }

        $user->save();

        app(ActualizarFotoPerfil::class)->handle(
            $user,
            $request->file('foto_perfil'),
            $request->boolean('remove_foto_perfil'),
        );

        return response()->json([
            'message' => 'Perfil actualizado correctamente.',
            'user' => $this->userPayload($user->fresh()),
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
        $user->loadMissing([
            'direcciones' => fn ($query) => $query
                ->orderByDesc('predeterminada')
                ->orderByDesc('id'),
            'conductor',
        ]);

        $direccion = $user->direcciones->first();
        $conductor = $user->conductor;

        return [
            'id' => $user->id,
            'name' => $user->name,
            'foto_perfil_url' => $user->foto_perfil_url,
            'email' => $user->email,
            'cedula' => $user->cedula,
            'phone' => $user->phone,
            'status' => $user->status,
            'roles' => $user->getRoleNames(),
            'direccion' => $direccion ? [
                'id' => $direccion->id,
                'tipo' => $direccion->tipo,
                'sector' => $direccion->sector,
                'calle' => $direccion->calle,
                'referencia' => $direccion->referencia,
                'lat' => $direccion->lat,
                'lon' => $direccion->lon,
                'predeterminada' => (bool) $direccion->predeterminada,
            ] : null,
            'conductor' => $conductor ? [
                'id' => $conductor->id,
                'estatus' => $conductor->estatus,
                'placa' => $conductor->placa,
                'marca' => $conductor->marca,
                'modelo' => $conductor->modelo,
                'color' => $conductor->color,
            ] : null,
            'created_at' => $user->created_at,
        ];
    }
}
