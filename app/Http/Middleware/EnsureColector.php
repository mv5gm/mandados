<?php

namespace App\Http\Middleware;

use App\Support\Roles;
use Closure;
use Illuminate\Http\Request;

class EnsureColector
{
    /**
     * Allow only users with the Colector role to manage viajes.
     */
    public function handle(Request $request, Closure $next): mixed
    {
        if (! Roles::isColector($request->user())) {
            return response()->json([
                'message' => 'Este módulo está disponible solo para usuarios con rol Colector.',
            ], 403);
        }

        return $next($request);
    }
}
