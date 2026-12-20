<?php

namespace App\Support;

use App\Models\Conductor;
use App\Models\User;
use App\Models\Viaje;

final class Roles
{
    public const COLECTOR = 'Colector';

    public const CONDUCTOR = 'conductor';

    public const CLIENTE = 'cliente';

    /**
     * El backend guarda "Colector" con mayúscula, pero comparamos sin
     * distinción para tolerar variaciones como "colector".
     */
    public static function isColector(?User $user): bool
    {
        return self::hasRole($user, self::COLECTOR);
    }

    public static function isConductor(?User $user): bool
    {
        return self::hasRole($user, self::CONDUCTOR);
    }

    public static function isCliente(?User $user): bool
    {
        return self::hasRole($user, self::CLIENTE);
    }

    private static function hasRole(?User $user, string $role): bool
    {
        return $user !== null && $user->getRoleNames()->contains(
            fn (string $name): bool => strtolower($name) === strtolower($role),
        );
    }

    /**
     * Indica si el perfil de conductor del usuario fue aprobado por un
     * administrador. Un conductor pendiente no puede usar los módulos de la app.
     */
    public static function conductorAprobado(?User $user): bool
    {
        if ($user === null) {
            return false;
        }

        return Conductor::query()
            ->where('usuario_id', $user->id)
            ->where('estatus', Conductor::ESTATUS_APROBADO)
            ->exists();
    }

    /**
     * Perfil de conductor vinculado al usuario autenticado, si existe.
     */
    public static function conductorId(?User $user): ?int
    {
        if ($user === null) {
            return null;
        }

        $id = Conductor::query()->where('usuario_id', $user->id)->value('id');

        return $id === null ? null : (int) $id;
    }

    /**
     * Viajes asignados al conductor autenticado.
     *
     * @return array<int, int>
     */
    public static function assignedViajeIds(?User $user): array
    {
        $conductorId = self::conductorId($user);

        if ($conductorId === null) {
            return [];
        }

        return Viaje::query()
            ->where('conductor_id', $conductorId)
            ->pluck('id')
            ->map(fn (mixed $id): int => (int) $id)
            ->all();
    }
}
