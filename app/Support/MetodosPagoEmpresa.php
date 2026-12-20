<?php

namespace App\Support;

use App\Models\MetodoPago;

/**
 * Catálogo de cuentas de pago de la empresa, no del conductor.
 */
final class MetodosPagoEmpresa
{
    /**
     * @return array<string, array{
     *     label: string,
     *     moneda: string,
     *     referencia_requerida: bool,
     *     datos: array<int, array{label: string, value: string}>
     * }>
     */
    public static function all(): array
    {
        return self::catalogo(soloActivos: true);
    }

    /**
     * Catálogo completo, incluyendo métodos inactivos.
     *
     * @return array<string, array{
     *     label: string,
     *     moneda: string,
     *     referencia_requerida: bool,
     *     datos: array<int, array{label: string, value: string}>
     * }>
     */
    public static function todos(): array
    {
        return self::catalogo(soloActivos: false);
    }

    /**
     * @return array<int, array{
     *     value: string,
     *     label: string,
     *     moneda: string,
     *     referencia_requerida: bool,
     *     datos: array<int, array{label: string, value: string}>
     * }>
     */
    public static function opciones(): array
    {
        $opciones = [];

        foreach (self::all() as $metodo => $detalles) {
            $opciones[] = [
                'value' => (string) $metodo,
                'label' => $detalles['label'],
                'moneda' => $detalles['moneda'],
                'referencia_requerida' => $detalles['referencia_requerida'],
                'datos' => $detalles['datos'],
            ];
        }

        return $opciones;
    }

    /**
     * @return array{
     *     label: string,
     *     moneda: string,
     *     referencia_requerida: bool,
     *     datos: array<int, array{label: string, value: string}>
     * }|null
     */
    public static function find(string $metodo): ?array
    {
        return self::all()[$metodo] ?? null;
    }

    /**
     * @return array<string, array{
     *     label: string,
     *     moneda: string,
     *     referencia_requerida: bool,
     *     datos: array<int, array{label: string, value: string}>
     * }>
     */
    private static function catalogo(bool $soloActivos): array
    {
        $query = MetodoPago::query()
            ->with('tipoMetodoPago')
            ->empresa()
            ->orderBy('id');

        if ($soloActivos) {
            $query->activo();
        }

        return $query->get()
            ->mapWithKeys(fn (MetodoPago $metodo): array => [
                $metodo->tipo => [
                    'label' => $metodo->nombre,
                    'moneda' => $metodo->moneda,
                    'referencia_requerida' => $metodo->referencia_requerida,
                    'datos' => $metodo->datosDePago(),
                ],
            ])
            ->all();
    }
}
