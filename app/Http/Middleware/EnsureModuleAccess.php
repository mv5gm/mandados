<?php

namespace App\Http\Middleware;

use App\Support\Roles;
use Closure;
use Illuminate\Http\Request;

class EnsureModuleAccess
{
    /**
     * Colectores gestionan todo; conductores solo consultan lo asignado.
     */
    public function handle(Request $request, Closure $next): mixed
    {
        $user = $request->user();

        $allowed = Roles::isColector($user)
            || (Roles::isConductor($user) && Roles::conductorId($user) !== null);

        if (! $allowed) {
            return response()->json([
                'message' => 'Este módulo está disponible solo para los roles Colector y conductor.',
            ], 403);
        }

        return $next($request);
    }
}
