<?php

namespace App\Http\Middleware;

use App\Support\Roles;
use Closure;
use Illuminate\Http\Request;

class EnsureModuleAccess
{
    /**
     * Colectores gestionan todo; conductores solo consultan lo asignado y
     * únicamente después de que un administrador apruebe su cuenta.
     */
    public function handle(Request $request, Closure $next): mixed
    {
        $user = $request->user();

        $esConductor = Roles::isConductor($user);
        $conductorAprobado = $esConductor && Roles::conductorAprobado($user);

        $allowed = Roles::isColector($user) || $conductorAprobado;

        if (! $allowed) {
            $message = $esConductor
                ? 'Tu cuenta de conductor está esperando por la aprobación del administrador.'
                : 'Este módulo está disponible solo para los roles Colector y conductor.';

            return response()->json(['message' => $message], 403);
        }

        return $next($request);
    }
}
