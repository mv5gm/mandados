<?php

namespace App\Actions;

use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/**
 * Guarda, reemplaza o elimina la foto de perfil de un usuario.
 * Las fotos se guardan en public/fotos-perfil (accesibles directamente por URL).
 * Sanea imágenes: redimensiona/comprime para que no superen 500 KB.
 */
final class ActualizarFotoPerfil
{
    private const CARPETA = 'fotos-perfil';

    private const MAX_BYTES = 512000; // 500 KB

    private const MAX_DIMENSION = 1280;

    public function handle(User $user, ?UploadedFile $foto, bool $eliminar = false): void
    {
        if ($foto !== null) {
            $this->borrarArchivo($user);

            $rutaRelativa = $this->guardarSanitizada($foto);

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

    private function guardarSanitizada(UploadedFile $foto): string
    {
        $destino = public_path(self::CARPETA);

        if (! is_dir($destino)) {
            mkdir($destino, 0755, true);
        }

        $nombre = pathinfo($foto->hashName(), PATHINFO_FILENAME).'.jpg';
        $ruta = $destino.DIRECTORY_SEPARATOR.$nombre;

        $this->procesarImagen($foto->getRealPath() ?: $foto->path(), $ruta);

        return self::CARPETA.'/'.$nombre;
    }

    /**
     * Redimensiona y comprime la imagen para que pese <= 500 KB.
     * Saneamiento (no rechaza por tamaño): ajusta dimensiones/calidad.
     */
    private function procesarImagen(string $origen, string $destino): void
    {
        $info = @getimagesize($origen);

        if ($info === false) {
            throw ValidationException::withMessages([
                'foto_perfil' => 'El archivo debe ser una imagen válida.',
            ]);
        }

        $mime = $info['mime'] ?? '';
        $src = $this->crearImagen($origen, $mime);

        if ($src === null) {
            throw ValidationException::withMessages([
                'foto_perfil' => 'El archivo debe ser una imagen válida.',
            ]);
        }

        $ancho = imagesx($src);
        $alto = imagesy($src);

        if ($ancho < 1 || $alto < 1) {
            imagedestroy($src);
            throw ValidationException::withMessages([
                'foto_perfil' => 'El archivo debe ser una imagen válida.',
            ]);
        }

        // Limitar dimensiones máximas (saneamiento).
        [$ancho, $alto] = $this->ajustarDimensiones($ancho, $alto, self::MAX_DIMENSION);

        $calidad = 85;
        $intentos = 0;

        do {
            $lienzo = imagecreatetruecolor($ancho, $alto);
            $blanco = imagecolorallocate($lienzo, 255, 255, 255);
            imagefill($lienzo, 0, 0, $blanco);
            imagecopyresampled($lienzo, $src, 0, 0, 0, 0, $ancho, $alto, imagesx($src), imagesy($src));

            imagejpeg($lienzo, $destino, $calidad);
            imagedestroy($lienzo);

            $tamano = file_exists($destino) ? (filesize($destino) ?: 0) : 0;

            if ($tamano <= self::MAX_BYTES) {
                imagedestroy($src);

                return;
            }

            // Primero bajar calidad; si ya es baja, reducir dimensiones.
            if ($calidad > 45) {
                $calidad -= 10;
            } else {
                $ancho = max(160, (int) round($ancho * 0.75));
                $alto = max(160, (int) round($alto * 0.75));
                $calidad = 75;
            }

            $intentos++;
        } while ($intentos < 12);

        // Último intento: dimensiones pequeñas y calidad baja.
        $lienzo = imagecreatetruecolor($ancho, $alto);
        $blanco = imagecolorallocate($lienzo, 255, 255, 255);
        imagefill($lienzo, 0, 0, $blanco);
        imagecopyresampled($lienzo, $src, 0, 0, 0, 0, $ancho, $alto, imagesx($src), imagesy($src));
        imagejpeg($lienzo, $destino, 35);
        imagedestroy($lienzo);
        imagedestroy($src);
    }

    /**
     * @return array{0:int,1:int}
     */
    private function ajustarDimensiones(int $ancho, int $alto, int $max): array
    {
        if ($ancho <= $max && $alto <= $max) {
            return [$ancho, $alto];
        }

        $escala = min($max / $ancho, $max / $alto);

        return [max(1, (int) round($ancho * $escala)), max(1, (int) round($alto * $escala))];
    }

    private function crearImagen(string $origen, string $mime)
    {
        return match ($mime) {
            'image/jpeg', 'image/jpg' => @imagecreatefromjpeg($origen),
            'image/png' => @imagecreatefrompng($origen),
            'image/gif' => @imagecreatefromgif($origen),
            'image/webp' => function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($origen) : null,
            'image/bmp', 'image/x-ms-bmp' => function_exists('imagecreatefrombmp') ? @imagecreatefrombmp($origen) : null,
            default => $this->crearImagenGenerica($origen),
        };
    }

    private function crearImagenGenerica(string $origen)
    {
        $contenido = @file_get_contents($origen);

        if ($contenido === false) {
            return null;
        }

        return @imagecreatefromstring($contenido);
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
