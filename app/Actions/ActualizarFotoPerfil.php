<?php

namespace App\Actions;

use App\Models\User;
use App\Support\ArchivosFotos;
use Illuminate\Http\UploadedFile;

/**
 * Guarda, reemplaza o elimina la foto de perfil de un usuario.
 * El destino depende de config('filesystems.uploads_disk'): un bucket (Laravel
 * Cloud) o, por defecto, public/fotos-perfil (accesible directamente por URL).
 */
final class ActualizarFotoPerfil
{
    private const CARPETA = 'fotos-perfil';

    public function __construct(private readonly SanitizarImagen $sanitizarImagen) {}

    public function handle(User $user, ?UploadedFile $foto, bool $eliminar = false): void
    {
        if ($foto !== null) {
            $this->borrarArchivo($user);

            $rutaRelativa = $this->sanitizarImagen->guardar($foto, self::CARPETA, 'foto_perfil');

            $user->forceFill([
                'foto_perfil' => $rutaRelativa,
            ])->save();

            return;
        }

        if ($eliminar) {
            $this->eliminar($user);
        }
    }

    public function eliminar(User $user): void
    {
        $this->borrarArchivo($user);

        if ($user->foto_perfil !== null) {
            $user->forceFill(['foto_perfil' => null])->save();
        }
    }

    private function borrarArchivo(User $user): void
    {
        ArchivosFotos::eliminar($user->foto_perfil);
    }
}
