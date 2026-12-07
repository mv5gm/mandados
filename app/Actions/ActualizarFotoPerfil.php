<?php

namespace App\Actions;

use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

/**
 * Guarda, reemplaza o elimina la foto de perfil de un usuario.
 * Las fotos se guardan en public/fotos-perfil (accesibles directamente por URL).
 */
final class ActualizarFotoPerfil
{
    private const CARPETA = 'fotos-perfil';

    public function __construct(private readonly SanitizarImagen $sanitizarImagen) {}

    public function handle(User $user, ?UploadedFile $foto, bool $eliminar = false): void
    {
        if ($foto !== null) {
            $this->borrarArchivo($user);

            $rutaRelativa = $this->sanitizarImagen->guardarEnPublic($foto, self::CARPETA, 'foto_perfil');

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
        if ($user->foto_perfil === null) {
            return;
        }

        $path = ltrim($user->foto_perfil, '/');
        $publicFile = public_path($path);

        if (is_file($publicFile)) {
            @unlink($publicFile);
        }

        // Compatibilidad con fotos antiguas guardadas en el disco public (storage).
        if (Storage::disk('public')->exists($path)) {
            Storage::disk('public')->delete($path);
        }
    }
}
