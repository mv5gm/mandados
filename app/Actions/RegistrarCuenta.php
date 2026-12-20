<?php

namespace App\Actions;

use App\Models\Conductor;
use App\Models\DireccionCliente;
use App\Models\DocumentoConductor;
use App\Models\MetodoPago;
use App\Models\Pedido;
use App\Models\User;
use App\Support\ArchivosFotos;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Role;
use Throwable;

/**
 * Registro completo de una cuenta desde la app: datos personales, datos
 * gráficos (selfie, cédula y firma), dirección y, para conductores, documentos
 * y datos del vehículo.
 *
 * El personal verifica manualmente las fotos; aquí solo se guardan.
 */
final class RegistrarCuenta
{
    /** Tamaño máximo de la firma recibida como data URL (PNG/JPEG en base64). */
    private const MAX_FIRMA_BYTES = 2097152; // 2 MB

    private const CARPETA_FIRMAS = 'firmas';

    private const CARPETA_CEDULAS = 'cedulas';

    public function __construct(private readonly SanitizarImagen $sanitizarImagen) {}

    /**
     * @param  array<string, mixed>  $data
     * @param  array<string, UploadedFile|null>  $documentos
     */
    public function handle(
        array $data,
        ?UploadedFile $fotoPerfil,
        ?UploadedFile $cedulaFoto,
        string $firma,
        array $documentos = [],
    ): User {
        $rutas = [];

        try {
            return DB::transaction(function () use ($data, $fotoPerfil, $cedulaFoto, $firma, $documentos, &$rutas): User {
                $user = User::create([
                    'name' => $data['name'],
                    'email' => $data['email'],
                    'cedula' => $data['cedula'],
                    'phone' => $data['phone'] ?? null,
                    'password' => $data['password'],
                    // Los conductores deben ser aprobados por un administrador
                    // antes de poder usar su cuenta; los clientes quedan activos.
                    'status' => ($data['role'] ?? null) === 'conductor'
                        ? User::STATUS_PENDING
                        : User::STATUS_ACTIVE,
                ]);

                $user->forceFill(['email_verified_at' => now()])->save();

                if ($fotoPerfil !== null) {
                    $rutas[] = $ruta = $this->sanitizarImagen->guardar(
                        $fotoPerfil,
                        'fotos-perfil',
                        'foto_perfil',
                    );
                    $user->foto_perfil = $ruta;
                }

                if ($cedulaFoto !== null) {
                    $rutas[] = $ruta = $this->sanitizarImagen->guardar(
                        $cedulaFoto,
                        self::CARPETA_CEDULAS,
                        'cedula_foto',
                    );
                    $user->cedula_foto = $ruta;
                }

                $firmaPath = $this->guardarFirma($firma);
                $rutas[] = $firmaPath;
                $user->firma = $firmaPath;
                $user->terminos_aceptados_el = now();
                $user->save();

                $this->asignarRol($user, (string) $data['role']);

                DireccionCliente::create([
                    'cliente_id' => $user->id,
                    'tipo' => 'Principal',
                    'sector' => $data['sector'],
                    'calle' => $data['calle'] ?? null,
                    'referencia' => $data['referencia'] ?? null,
                    'lat' => $data['lat'],
                    'lon' => $data['lon'],
                    'predeterminada' => true,
                ]);

                if (($data['role'] ?? null) === 'conductor') {
                    $this->crearConductor($user, $data, $documentos, $rutas);
                }

                return $user;
            });
        } catch (Throwable $error) {
            foreach ($rutas as $ruta) {
                ArchivosFotos::eliminar($ruta);
            }

            throw $error;
        }
    }

    private function asignarRol(User $user, string $role): void
    {
        if (in_array($role, ['cliente', 'conductor'], true)
            && Role::where('name', $role)->where('guard_name', 'web')->exists()) {
            $user->assignRole($role);
        }
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  array<string, UploadedFile|null>  $documentos
     * @param  array<int, string>  $rutas
     */
    private function crearConductor(User $user, array $data, array $documentos, array &$rutas): void
    {
        $direccion = trim(implode(', ', array_filter([
            $data['sector'] ?? null,
            $data['calle'] ?? null,
        ])));

        $conductor = Conductor::create([
            'usuario_id' => $user->id,
            'direccion' => $direccion === '' ? null : $direccion,
            'telefono_contacto_emergencia' => $data['phone'] ?? null,
            'marca' => $data['marca'],
            'modelo' => $data['modelo'],
            'color' => $data['color'],
            'placa' => strtoupper((string) $data['placa']),
            'estatus' => Conductor::ESTATUS_PENDIENTE,
            'disponible' => false,
        ]);

        $this->crearMetodosPagoPorDefecto($conductor);

        foreach ($documentos as $tipo => $archivo) {
            if (! $archivo instanceof UploadedFile) {
                continue;
            }

            $rutas[] = $path = $this->sanitizarImagen->guardar(
                $archivo,
                'documentos-conductores/'.$conductor->id,
                $tipo,
            );

            DocumentoConductor::create([
                'conductor_id' => $conductor->id,
                'tipo' => $tipo,
                'path' => $path,
                'estado' => DocumentoConductor::ESTADO_PENDIENTE,
            ]);
        }
    }

    /**
     * Crea los métodos de pago en efectivo con los que todo conductor nuevo
     * puede registrar cobros. Puede editarlos o desactivarlos luego.
     */
    private function crearMetodosPagoPorDefecto(Conductor $conductor): void
    {
        $metodos = [
            [
                'nombre' => 'Efectivo Bs',
                'tipo' => Pedido::PAYMENT_CASH_VES,
                'moneda' => 'VES',
            ],
            [
                'nombre' => 'Efectivo USD',
                'tipo' => Pedido::PAYMENT_CASH_USD,
                'moneda' => 'USD',
            ],
        ];

        foreach ($metodos as $metodo) {
            MetodoPago::create([
                ...$metodo,
                'es_empresa' => false,
                'conductor_id' => $conductor->id,
                'referencia_requerida' => false,
                'predeterminado' => false,
                'activo' => true,
            ]);
        }
    }

    /**
     * Convierte la firma dibujada (data URL) en un archivo dentro del almacenamiento.
     */
    private function guardarFirma(string $firma): string
    {
        if (! preg_match('#^data:image/(png|jpe?g);base64,(.+)$#s', trim($firma), $matches)) {
            throw ValidationException::withMessages([
                'firma_base64' => 'La firma no tiene un formato válido.',
            ]);
        }

        $binario = base64_decode(preg_replace('/\s+/', '', $matches[2]) ?? '', true);

        if ($binario === false || $binario === '') {
            throw ValidationException::withMessages([
                'firma_base64' => 'La firma no tiene un formato válido.',
            ]);
        }

        if (strlen($binario) > self::MAX_FIRMA_BYTES) {
            throw ValidationException::withMessages([
                'firma_base64' => 'La firma es demasiado grande.',
            ]);
        }

        $temporal = tempnam(sys_get_temp_dir(), 'mandados_firma_');

        if ($temporal === false || file_put_contents($temporal, $binario) === false) {
            throw ValidationException::withMessages([
                'firma_base64' => 'No se pudo procesar la firma.',
            ]);
        }

        try {
            if (@getimagesize($temporal) === false) {
                throw ValidationException::withMessages([
                    'firma_base64' => 'La firma no es una imagen válida.',
                ]);
            }

            $extension = strtolower($matches[1]) === 'png' ? 'png' : 'jpg';
            $rutaRelativa = self::CARPETA_FIRMAS.'/'.Str::uuid().'.'.$extension;

            ArchivosFotos::guardar($temporal, $rutaRelativa);

            return $rutaRelativa;
        } finally {
            if (is_file($temporal)) {
                @unlink($temporal);
            }
        }
    }
}
