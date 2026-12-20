<?php

namespace App\Models;

use Database\Factories\TipoMetodoPagoFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\Rule;

#[Fillable([
    'codigo',
    'nombre',
    'moneda',
    'referencia_requerida',
    'campos',
    'activo',
    'orden',
])]
class TipoMetodoPago extends Model
{
    /** @use HasFactory<TipoMetodoPagoFactory> */
    use HasFactory;

    protected $table = 'tipos_metodo_pago';

    /**
     * Columnas de metodos_pago que pueden formar parte de la configuración.
     *
     * @var array<int, string>
     */
    public const CAMPOS_DISPONIBLES = [
        'banco',
        'cuenta',
        'tipo_cuenta',
        'titular',
        'cedula',
        'telefono',
        'email',
        'id_billetera',
    ];

    /**
     * Configuración por defecto de los tipos de métodos de pago conocidos.
     *
     * @return array<int, array{
     *     codigo: string,
     *     nombre: string,
     *     moneda: string,
     *     referencia_requerida: bool,
     *     orden: int
     * }>
     */
    public static function predeterminados(): array
    {
        return [
            [
                'codigo' => 'efectivo_usd',
                'nombre' => 'Efectivo USD',
                'moneda' => 'USD',
                'referencia_requerida' => false,
                'orden' => 1,
            ],
            [
                'codigo' => 'efectivo_ves',
                'nombre' => 'Efectivo Bs',
                'moneda' => 'VES',
                'referencia_requerida' => false,
                'orden' => 2,
            ],
            [
                'codigo' => 'transferencia_ves',
                'nombre' => 'Transferencia Bs',
                'moneda' => 'VES',
                'referencia_requerida' => true,
                'orden' => 3,
            ],
            [
                'codigo' => 'pago_movil',
                'nombre' => 'Pago móvil',
                'moneda' => 'VES',
                'referencia_requerida' => true,
                'orden' => 4,
            ],
            [
                'codigo' => 'zinli',
                'nombre' => 'Zinli',
                'moneda' => 'USD',
                'referencia_requerida' => true,
                'orden' => 5,
            ],
            [
                'codigo' => 'zelle',
                'nombre' => 'Zelle',
                'moneda' => 'USD',
                'referencia_requerida' => true,
                'orden' => 6,
            ],
            [
                'codigo' => 'binance',
                'nombre' => 'Binance',
                'moneda' => 'USD',
                'referencia_requerida' => true,
                'orden' => 7,
            ],
            [
                'codigo' => 'paypal',
                'nombre' => 'PayPal',
                'moneda' => 'USD',
                'referencia_requerida' => true,
                'orden' => 8,
            ],
            [
                'codigo' => 'airtm',
                'nombre' => 'Airtm',
                'moneda' => 'USD',
                'referencia_requerida' => true,
                'orden' => 9,
            ],
            [
                'codigo' => 'wally',
                'nombre' => 'Wally',
                'moneda' => 'USD',
                'referencia_requerida' => true,
                'orden' => 10,
            ],
            [
                'codigo' => 'bybit',
                'nombre' => 'Bybit',
                'moneda' => 'USD',
                'referencia_requerida' => true,
                'orden' => 11,
            ],
        ];
    }

    /**
     * Campos que debe completar el usuario según el tipo de método de pago.
     *
     * @return array<string, array<int, array{
     *     clave: string,
     *     etiqueta: string,
     *     placeholder: string,
     *     tipo_campo: string,
     *     opciones?: array<int, string>
     * }>>
     */
    public static function camposPorTipo(): array
    {
        return [
            'efectivo_usd' => [],
            'efectivo_ves' => [],
            'transferencia_ves' => [
                [
                    'clave' => 'banco',
                    'etiqueta' => 'Banco',
                    'placeholder' => 'Ej. Banesco',
                    'tipo_campo' => 'text',
                ],
                [
                    'clave' => 'cuenta',
                    'etiqueta' => 'Número de cuenta',
                    'placeholder' => 'Ej. 0134-0000-0000-0000-0000',
                    'tipo_campo' => 'text',
                ],
                [
                    'clave' => 'tipo_cuenta',
                    'etiqueta' => 'Tipo de cuenta',
                    'placeholder' => 'Selecciona una opción',
                    'tipo_campo' => 'select',
                    'opciones' => ['Ahorro', 'Corriente'],
                ],
                [
                    'clave' => 'titular',
                    'etiqueta' => 'Nombre del titular',
                    'placeholder' => 'Nombre del titular',
                    'tipo_campo' => 'text',
                ],
                [
                    'clave' => 'cedula',
                    'etiqueta' => 'Cédula / RIF',
                    'placeholder' => 'Ej. V-12345678',
                    'tipo_campo' => 'text',
                ],
            ],
            'pago_movil' => [
                [
                    'clave' => 'banco',
                    'etiqueta' => 'Banco receptor',
                    'placeholder' => 'Ej. Banesco',
                    'tipo_campo' => 'text',
                ],
                [
                    'clave' => 'telefono',
                    'etiqueta' => 'Número de teléfono',
                    'placeholder' => 'Ej. 0414-0000000',
                    'tipo_campo' => 'phone',
                ],
                [
                    'clave' => 'cedula',
                    'etiqueta' => 'Cédula / RIF',
                    'placeholder' => 'Ej. V-12345678',
                    'tipo_campo' => 'text',
                ],
            ],
            'zinli' => [
                [
                    'clave' => 'email',
                    'etiqueta' => 'Correo',
                    'placeholder' => 'correo@ejemplo.com',
                    'tipo_campo' => 'email',
                ],
                [
                    'clave' => 'titular',
                    'etiqueta' => 'Nombre del titular',
                    'placeholder' => 'Nombre del titular',
                    'tipo_campo' => 'text',
                ],
            ],
            'zelle' => [
                [
                    'clave' => 'email',
                    'etiqueta' => 'Correo',
                    'placeholder' => 'correo@ejemplo.com',
                    'tipo_campo' => 'email',
                ],
                [
                    'clave' => 'titular',
                    'etiqueta' => 'Nombre completo del titular',
                    'placeholder' => 'Nombre completo del titular',
                    'tipo_campo' => 'text',
                ],
            ],
            'binance' => [
                [
                    'clave' => 'email',
                    'etiqueta' => 'Correo',
                    'placeholder' => 'correo@ejemplo.com',
                    'tipo_campo' => 'email',
                ],
                [
                    'clave' => 'id_billetera',
                    'etiqueta' => 'ID de Binance',
                    'placeholder' => 'Ej. 123456789',
                    'tipo_campo' => 'text',
                ],
            ],
            'paypal' => [
                [
                    'clave' => 'email',
                    'etiqueta' => 'Correo',
                    'placeholder' => 'correo@ejemplo.com',
                    'tipo_campo' => 'email',
                ],
            ],
            'airtm' => [
                [
                    'clave' => 'email',
                    'etiqueta' => 'Correo',
                    'placeholder' => 'correo@ejemplo.com',
                    'tipo_campo' => 'email',
                ],
            ],
            'wally' => [
                [
                    'clave' => 'telefono',
                    'etiqueta' => 'Número de teléfono',
                    'placeholder' => '+58 412 0000000',
                    'tipo_campo' => 'phone',
                ],
            ],
            'bybit' => [
                [
                    'clave' => 'email',
                    'etiqueta' => 'Correo',
                    'placeholder' => 'correo@ejemplo.com',
                    'tipo_campo' => 'email',
                ],
            ],
        ];
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'referencia_requerida' => 'boolean',
            'campos' => 'array',
            'activo' => 'boolean',
        ];
    }

    /**
     * @param  Builder<TipoMetodoPago>  $query
     */
    public function scopeActivo(Builder $query): void
    {
        $query->where('activo', true);
    }

    /**
     * @param  Builder<TipoMetodoPago>  $query
     */
    public function scopeOrdenado(Builder $query): void
    {
        $query->orderBy('orden')->orderBy('nombre');
    }

    /**
     * Opciones para formularios y clientes de la API.
     *
     * @return array<int, array{
     *     value: string,
     *     label: string,
     *     moneda: string,
     *     referencia_requerida: bool,
     *     activo: bool,
     *     campos: array<int, array<string, mixed>>
     * }>
     */
    public static function opciones(bool $soloActivos = true): array
    {
        $query = self::query()->ordenado();

        if ($soloActivos) {
            $query->activo();
        }

        return $query->get()
            ->map(fn (self $tipo): array => [
                'value' => $tipo->codigo,
                'label' => $tipo->nombre,
                'moneda' => $tipo->moneda,
                'referencia_requerida' => (bool) $tipo->referencia_requerida,
                'activo' => (bool) $tipo->activo,
                'campos' => $tipo->campos ?? [],
            ])
            ->values()
            ->all();
    }

    /**
     * Reglas de validación para los campos configurados de este tipo.
     *
     * @return array<string, array<int, mixed>>
     */
    public function reglasCampos(): array
    {
        $reglas = [];

        foreach ($this->campos ?? [] as $campo) {
            $clave = $campo['clave'] ?? null;

            if (! is_string($clave) || $clave === '') {
                continue;
            }

            $regla = ['required', 'string', 'max:'.$this->maximoParaCampo($clave)];

            if (($campo['tipo_campo'] ?? 'text') === 'email') {
                $regla[] = 'email';
            }

            if (! empty($campo['opciones']) && is_array($campo['opciones'])) {
                $regla[] = Rule::in($campo['opciones']);
            }

            $reglas[$clave] = $regla;
        }

        return $reglas;
    }

    /**
     * Claves de los campos configurados para este tipo.
     *
     * @return array<int, string>
     */
    public function clavesCampos(): array
    {
        return collect($this->campos ?? [])
            ->pluck('clave')
            ->filter(fn (mixed $clave): bool => is_string($clave) && $clave !== '')
            ->values()
            ->all();
    }

    private function maximoParaCampo(string $clave): int
    {
        return match ($clave) {
            'cedula' => 20,
            'telefono', 'tipo_cuenta' => 30,
            'banco', 'cuenta' => 60,
            'email' => 255,
            default => 120,
        };
    }
}
