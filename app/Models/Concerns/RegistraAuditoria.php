<?php

namespace App\Models\Concerns;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

/**
 * Rellena automáticamente created_by / updated_by / deleted_by con el usuario
 * autenticado. Solo escribe las columnas declaradas en el modelo como fillable.
 */
trait RegistraAuditoria
{
    protected static function bootRegistraAuditoria(): void
    {
        static::creating(function (Model $model): void {
            self::asignarUsuarioAuditoria($model, 'created_by');
        });

        static::updating(function (Model $model): void {
            self::asignarUsuarioAuditoria($model, 'updated_by');
        });

        static::deleting(function (Model $model): void {
            self::asignarUsuarioAuditoria($model, 'deleted_by');

            // SoftDeletes solo persiste deleted_at/updated_at en runSoftDelete,
            // así que guardamos deleted_by justo antes de borrar lógicamente.
            if ($model->isDirty('deleted_by') && method_exists($model, 'runSoftDelete')) {
                $model->saveQuietly();
            }
        });
    }

    private static function asignarUsuarioAuditoria(Model $model, string $columna): void
    {
        $userId = Auth::id();

        if ($userId === null || ! in_array($columna, $model->getFillable(), true)) {
            return;
        }

        $model->setAttribute($columna, $userId);
    }
}
