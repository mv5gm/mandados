<?php

namespace App\Support;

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
        /** @var array<string, array{
         *     label: string,
         *     moneda: string,
         *     referencia_requerida: bool,
         *     datos: array<int, array{label: string, value: string}>
         * }> $metodos
         */
        $metodos = config('pagos_empresa.metodos', []);

        return $metodos;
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
}
