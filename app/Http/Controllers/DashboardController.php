<?php

namespace App\Http\Controllers;

use App\Models\Gasto;
use App\Models\OtroIngreso;
use App\Models\Pago;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    /**
     * Show the financial dashboard for administrators.
     */
    public function __invoke(Request $request): Response
    {
        $user = $request->user();
        $esAdmin = $user->hasRole('admin');

        return Inertia::render('Dashboard', [
            'finanzas' => $esAdmin ? $this->finanzas() : null,
            'roles' => $user->getRoleNames(),
            'permissionsCount' => $user->getAllPermissions()->count(),
        ]);
    }

    /**
     * Build the income, expense and profit summaries.
     *
     * @return array<string, mixed>
     */
    private function finanzas(): array
    {
        $hoy = now();
        $inicioMeses = $hoy->copy()->startOfMonth()->subMonths(11)->startOfDay();
        $inicioDias = $hoy->copy()->subDays(29)->startOfDay();
        $desde = $inicioMeses->lt($inicioDias) ? $inicioMeses : $inicioDias;

        $ingresosPorDia = $this->porDia('pagos', 'created_at', $desde, [
            Pago::ESTADO_RECHAZADO,
            Pago::ESTADO_REEMBOLSADO,
        ]);
        $gastosPorDia = $this->porDia('gastos', 'fecha', $desde);

        $dias = [];

        for ($i = 29; $i >= 0; $i--) {
            $fecha = $hoy->copy()->subDays($i);
            $clave = $fecha->toDateString();
            $ingresos = $ingresosPorDia[$clave] ?? 0.0;
            $gastos = $gastosPorDia[$clave] ?? 0.0;

            $dias[] = [
                'fecha' => $clave,
                'label' => $fecha->format('d/m'),
                'ingresos' => round($ingresos, 2),
                'gastos' => round($gastos, 2),
                'ganancia' => round($ingresos - $gastos, 2),
            ];
        }

        $meses = [];

        for ($i = 11; $i >= 0; $i--) {
            $mes = $hoy->copy()->startOfMonth()->subMonths($i);
            $clave = $mes->format('Y-m');
            $ingresos = 0.0;
            $gastos = 0.0;

            foreach ($ingresosPorDia as $dia => $total) {
                if (str_starts_with((string) $dia, $clave)) {
                    $ingresos += $total;
                }
            }

            foreach ($gastosPorDia as $dia => $total) {
                if (str_starts_with((string) $dia, $clave)) {
                    $gastos += $total;
                }
            }

            $meses[] = [
                'clave' => $clave,
                'label' => $mes->format('m/Y'),
                'ingresos' => round($ingresos, 2),
                'gastos' => round($gastos, 2),
                'ganancia' => round($ingresos - $gastos, 2),
            ];
        }

        $ingresosTotales = (float) Pago::query()
            ->whereNotIn('estado', [Pago::ESTADO_RECHAZADO, Pago::ESTADO_REEMBOLSADO])
            ->sum('monto_usd');
        $gastosTotales = (float) Gasto::query()->sum('monto_usd');
        $otrosIngresosTotales = (float) OtroIngreso::query()->sum('monto_usd');

        $mesActual = $meses[array_key_last($meses)];
        $claveHoy = $hoy->toDateString();
        $ingresosHoy = $ingresosPorDia[$claveHoy] ?? 0.0;
        $gastosHoy = $gastosPorDia[$claveHoy] ?? 0.0;
        $otrosIngresosMes = (float) OtroIngreso::query()
            ->whereBetween('fecha', [
                $hoy->copy()->startOfMonth()->toDateString(),
                $hoy->copy()->endOfMonth()->toDateString(),
            ])
            ->sum('monto_usd');
        $otrosIngresosHoy = (float) OtroIngreso::query()
            ->whereDate('fecha', $claveHoy)
            ->sum('monto_usd');

        return [
            'totales' => [
                'ingresos' => round($ingresosTotales, 2),
                'gastos' => round($gastosTotales, 2),
                'ganancia' => round($ingresosTotales - $gastosTotales, 2),
                'ingresos_mes' => $mesActual['ingresos'],
                'gastos_mes' => $mesActual['gastos'],
                'ganancia_mes' => $mesActual['ganancia'],
                'ingresos_hoy' => round($ingresosHoy, 2),
                'gastos_hoy' => round($gastosHoy, 2),
                'ganancia_hoy' => round($ingresosHoy - $gastosHoy, 2),
                'otros_ingresos' => round($otrosIngresosTotales, 2),
                'otros_ingresos_mes' => round($otrosIngresosMes, 2),
                'otros_ingresos_hoy' => round($otrosIngresosHoy, 2),
            ],
            'dias' => $dias,
            'meses' => $meses,
        ];
    }

    /**
     * Sum the USD amounts grouped by day.
     *
     * @param  array<int, string>  $excluir
     * @return array<string, float>
     */
    private function porDia(string $tabla, string $columna, Carbon $desde, array $excluir = []): array
    {
        $query = DB::table($tabla)->whereDate($columna, '>=', $desde->toDateString());

        if ($excluir !== []) {
            $query->whereNotIn('estado', $excluir);
        }

        return $query
            ->selectRaw("DATE({$columna}) as dia, SUM(monto_usd) as total")
            ->groupByRaw("DATE({$columna})")
            ->pluck('total', 'dia')
            ->map(fn (mixed $total): float => (float) $total)
            ->all();
    }
}
