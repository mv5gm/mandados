<?php

namespace App\Support;

use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;

/**
 * Almacenamiento de fotos/documentos subidos por los usuarios.
 *
 * Por defecto usa el disco "public" (storage/app/public), servido por /storage
 * (requiere `php artisan storage:link`). En Laravel Cloud el filesystem es
 * efímero, así que se debe configurar UPLOADS_DISK con el disco del bucket (S3).
 *
 * Mantiene compatibilidad de lectura con archivos antiguos guardados en public/.
 */
final class ArchivosFotos
{
    /**
     * Nombre del disco donde se guardan los archivos.
     * Por defecto "public" (storage/app/public).
     */
    public static function disco(): string
    {
        $disco = config('filesystems.uploads_disk', 'public');

        if (! is_string($disco) || trim($disco) === '') {
            return 'public';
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

        $stream = fopen($rutaTemporal, 'rb');

        if ($stream === false) {
            throw new RuntimeException('No se pudo leer la imagen procesada.');
        }

        try {
            $guardado = Storage::disk($disco)->put($rutaRelativa, $stream);
        } finally {
            if (is_resource($stream)) {
                fclose($stream);
            }
        }

        if (! $guardado) {
            throw new RuntimeException('No se pudo guardar la imagen en el almacenamiento.');
        }
    }

    /**
     * Elimina un archivo de todos los lugares donde pudo haberse guardado
     * (disco configurado + ubicaciones legacy en public/).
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

        try {
            Storage::disk($disco)->delete($path);
        } catch (Throwable) {
            // Si el disco no responde, igual intentamos borrar copias locales.
        }

        // Compatibilidad: fotos antiguas guardadas directamente en public/.
        if (is_file(public_path($path))) {
            @unlink(public_path($path));
        }

        if (is_file(public_path('uploads/'.$path))) {
            @unlink(public_path('uploads/'.$path));
        }

        // Compatibilidad con el disco local "public" cuando el configurado es otro.
        if ($disco !== 'public') {
            try {
                Storage::disk('public')->delete($path);
            } catch (Throwable) {
                // Ignorar.
            }
        }
    }

    /**
     * URL pública de un archivo guardado.
     * Prioriza el disco configurado y mantiene compatibilidad con rutas legacy.
     */
    public static function url(?string $ruta): ?string
    {
        $path = ltrim((string) $ruta, '/');

        if ($path === '') {
            return null;
        }

        $disco = self::disco();

        // Disco remoto (S3/bucket): no consultamos existencia (evita HEAD por imagen).
        if (! self::esDiscoLocal($disco)) {
            $url = self::urlDelDisco($disco, $path);
            if ($url !== null) {
                return $url;
            }
        } else {
            try {
                if (Storage::disk($disco)->exists($path)) {
                    $url = self::urlDelDisco($disco, $path);
                    if ($url !== null) {
                        return $url;
                    }
                }
            } catch (Throwable) {
                // Continuar con fallbacks.
            }
        }

        // Compatibilidad: fotos nuevas/antiguas guardadas directamente en public/.
        if (is_file(public_path($path))) {
            return asset($path);
        }

        if (is_file(public_path('uploads/'.$path))) {
            return asset('uploads/'.$path);
        }

        // Compatibilidad: disco local "public" aunque el configurado sea otro.
        if ($disco !== 'public') {
            try {
                if (Storage::disk('public')->exists($path)) {
                    return self::urlDelDisco('public', $path);
                }
            } catch (Throwable) {
                // Ignorar.
            }
        }

        return null;
    }

    /**
     * Resuelve una ruta guardada a una ruta de archivo local legible.
     * Útil para PDFs (DomPDF) que necesitan embeber la imagen.
     */
    public static function rutaLocal(?string $ruta): ?string
    {
        $path = ltrim((string) $ruta, '/');

        if ($path === '') {
            return null;
        }

        $disco = self::disco();

        if (self::esDiscoLocal($disco)) {
            try {
                if (Storage::disk($disco)->exists($path)) {
                    return Storage::disk($disco)->path($path);
                }
            } catch (Throwable) {
                // Continuar con fallbacks.
            }
        }

        // Fallbacks legacy / local.
        foreach ([public_path($path), public_path('uploads/'.$path)] as $archivo) {
            if (is_file($archivo)) {
                return $archivo;
            }
        }

        if ($disco !== 'public') {
            try {
                if (Storage::disk('public')->exists($path)) {
                    return Storage::disk('public')->path($path);
                }
            } catch (Throwable) {
                // Ignorar.
            }
        }

        return null;
    }

    public static function esDiscoLocal(string $disco): bool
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
