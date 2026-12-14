<?php

namespace App\Actions;

use App\Support\ArchivosFotos;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;

/**
 * Sanea y guarda una imagen redimensionándola/comprimiéndola.
 * No rechaza por tamaño: ajusta hasta <= 500 KB. Solo valida que sea imagen.
 *
 * El destino depende de config('filesystems.uploads_disk'): un bucket (Laravel
 * Cloud) o, por defecto, el directorio public/ del proyecto.
 */
final class SanitizarImagen
{
    private const MAX_BYTES = 512000; // 500 KB

    private const MAX_DIMENSION = 1280;

    public function guardar(UploadedFile $foto, string $carpeta, string $campo = 'foto'): string
    {
        $nombre = pathinfo($foto->hashName(), PATHINFO_FILENAME).'.jpg';
        $rutaRelativa = trim($carpeta, '/').'/'.$nombre;

        $temporal = tempnam(sys_get_temp_dir(), 'mandados_img_');

        if ($temporal === false) {
            throw ValidationException::withMessages([
                $campo => 'No se pudo procesar la imagen.',
            ]);
        }

        try {
            $this->procesar($foto->getRealPath() ?: $foto->path(), $temporal, $campo);
            ArchivosFotos::guardar($temporal, $rutaRelativa);
        } finally {
            if (is_file($temporal)) {
                @unlink($temporal);
            }
        }

        return $rutaRelativa;
    }

    private function procesar(string $origen, string $destino, string $campo): void
    {
        $info = @getimagesize($origen);

        if ($info === false) {
            throw ValidationException::withMessages([
                $campo => 'El archivo debe ser una imagen válida.',
            ]);
        }

        $mime = $info['mime'] ?? '';
        $src = $this->crearImagen($origen, $mime);

        if ($src === null) {
            throw ValidationException::withMessages([
                $campo => 'El archivo debe ser una imagen válida.',
            ]);
        }

        $ancho = imagesx($src);
        $alto = imagesy($src);

        if ($ancho < 1 || $alto < 1) {
            imagedestroy($src);
            throw ValidationException::withMessages([
                $campo => 'El archivo debe ser una imagen válida.',
            ]);
        }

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

            if ($calidad > 45) {
                $calidad -= 10;
            } else {
                $ancho = max(160, (int) round($ancho * 0.75));
                $alto = max(160, (int) round($alto * 0.75));
                $calidad = 75;
            }

            $intentos++;
        } while ($intentos < 12);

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
}
