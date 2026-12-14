<?php

namespace App\Support;

use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;

/**
 * Almacenamiento de las fotos subidas por los usuarios (pedidos y perfiles).
 *
 * En desarrollo local, si no hay disco configurado, se guardan directamente en
 * public/ para que Nginx/Apache las sirva sin necesidad de storage:link.
 *
 * En Laravel Cloud el sistema de archivos es efímero, así que se debe configurar
 * UPLOADS_DISK con el nombre del disco del bucket (Laravel Cloud lo inyecta como
 * un disco S3). Así las fotos sobreviven a los despliegues.
 */
final class ArchivosFotos
{
    /**
     * Nombre del disco donde se guardan las fotos, o null para public/.
     */
    public static function disco(): ?string
    {
        $disco = config('filesystems.uploads_disk');

        if (! is_string($disco) || trim($disco) === '') {
            return null;
        }

        return trim($disco);
    }

    /**
     * Mueve una imagen ya procesada (en un archivo temporal) a su destino final.
     */
    public static function guardar(string $rutaTemporal, string $rutaRelativa): void
    {
        $rutaRelativa = ltrim($rutaRelativa, '/');
        $disco = self::disco();

        if ($disco !== null) {
            $stream = fopen($rutaTemporal, 'rb');

            if ($stream === false) {
                throw new RuntimeException('No se pudo leer la imagen procesada.');
            }

            try {
                if (! Storage::disk($disco)->put($rutaRelativa, $stream)) {
                    throw new RuntimeException('No se pudo guardar la imagen en el almacenamiento.');
                }
            } finally {
                if (is_resource($stream)) {
                    fclose($stream);
                }
            }

            return;
        }

        $destino = public_path($rutaRelativa);
        $directorio = dirname($destino);

        if (! is_dir($directorio) && ! mkdir($directorio, 0755, true) && ! is_dir($directorio)) {
            throw new RuntimeException('No se pudo crear el directorio de las fotos.');
        }

        if (@rename($rutaTemporal, $destino)) {
            return;
        }

        if (! @copy($rutaTemporal, $destino)) {
            throw new RuntimeException('No se pudo guardar la imagen.');
        }

        @unlink($rutaTemporal);
    }

    /**
     * Elimina una foto de todos los lugares donde pudo haberse guardado.
     */
    public static function eliminar(?string $ruta): void
    {
        if ($ruta === null) {
            return;
        }

        $path = ltrim($ruta, '/');

        if ($path === '') {
            return;
        }

        $disco = self::disco();

        if ($disco !== null) {
            try {
                Storage::disk($disco)->delete($path);
            } catch (Throwable) {
                // Si el bucket no responde, igual intentamos borrar la copia local.
            }
        }

        if (is_file(public_path($path))) {
            @unlink(public_path($path));
        }

        // Compatibilidad con fotos antiguas guardadas en el disco local "public".
        try {
            Storage::disk('public')->delete($path);
        } catch (Throwable) {
            // Sin storage:link el disco local puede no existir; no es un error.
        }
    }

    /**
     * URL pública de una foto guardada, soportando disco remoto y archivos antiguos.
     */
    public static function url(?string $ruta): ?string
    {
        $path = ltrim((string) $ruta, '/');

        if ($path === '') {
            return null;
        }

        $disco = self::disco();

        if ($disco !== null) {
            if (self::esDiscoLocal($disco)) {
                try {
                    if (Storage::disk($disco)->exists($path)) {
                        $url = self::urlDelDisco($disco, $path);

                        if ($url !== null) {
                            return $url;
                        }
                    }
                } catch (Throwable) {
                    // Si el disco no está disponible, buscamos en los archivos locales.
                }
            } else {
                // En un bucket remoto no consultamos la existencia: cada comprobación
                // es una petición HEAD y las fotos se guardan ahí siempre.
                $url = self::urlDelDisco($disco, $path);

                if ($url !== null) {
                    return $url;
                }
            }
        }

        // Fotos nuevas y antiguas guardadas directamente en public/.
        if (is_file(public_path($path))) {
            return asset($path);
        }

        if (is_file(public_path('uploads/'.$path))) {
            return asset('uploads/'.$path);
        }

        // Fotos antiguas en el disco local "public" (storage:link).
        try {
            if (Storage::disk('public')->exists($path)) {
                return self::urlDelDisco('public', $path);
            }
        } catch (Throwable) {
            // Ignoramos discos locales no disponibles.
        }

        return null;
    }

    private static function esDiscoLocal(string $disco): bool
    {
        return config('filesystems.disks.'.$disco.'.driver') === 'local';
    }

    private static function urlDelDisco(string $disco, string $path): ?string
    {
        $filesystem = Storage::disk($disco);

        try {
            $url = (string) $filesystem->url($path);

            if ($url !== '') {
                return preg_match('#^https?://#i', $url) === 1
                    ? $url
                    : asset(ltrim($url, '/'));
            }
        } catch (Throwable) {
            // Algunos discos remotos no exponen URL pública; probamos una firmada.
        }

        try {
            return $filesystem->temporaryUrl($path, now()->addHours(6));
        } catch (Throwable) {
            return null;
        }
    }
}
