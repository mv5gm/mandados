<?php

namespace App\Models;

use Database\Factories\GastoFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'fecha',
    'categoria',
    'concepto',
    'monto',
    'moneda',
    'tasa',
    'monto_usd',
    'referencia',
    'notas',
    'creado_por',
])]
class Gasto extends Model
{
    protected $table = 'gastos';

    /** @use HasFactory<GastoFactory> */
    use HasFactory;

    public const CATEGORIA_OPERACIONES = 'operaciones';

    public const CATEGORIA_COMBUSTIBLE = 'combustible';

    public const CATEGORIA_MANTENIMIENTO = 'mantenimiento';

    public const CATEGORIA_SUELDOS = 'sueldos';

    public const CATEGORIA_ALQUILER = 'alquiler';

    public const CATEGORIA_SERVICIOS = 'servicios';

    public const CATEGORIA_IMPUESTOS = 'impuestos';

    public const CATEGORIA_PUBLICIDAD = 'publicidad';

    public const CATEGORIA_OTROS = 'otros';

    /**
     * Categorías disponibles para clasificar los gastos.
     *
     * @var array<string, string>
     */
    public const CATEGORIAS = [
        self::CATEGORIA_OPERACIONES => 'Operaciones',
        self::CATEGORIA_COMBUSTIBLE => 'Combustible',
        self::CATEGORIA_MANTENIMIENTO => 'Mantenimiento',
        self::CATEGORIA_SUELDOS => 'Sueldos y salarios',
        self::CATEGORIA_ALQUILER => 'Alquiler',
        self::CATEGORIA_SERVICIOS => 'Servicios',
        self::CATEGORIA_IMPUESTOS => 'Impuestos',
        self::CATEGORIA_PUBLICIDAD => 'Publicidad',
        self::CATEGORIA_OTROS => 'Otros',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'fecha' => 'date',
            'monto' => 'decimal:2',
            'tasa' => 'decimal:4',
            'monto_usd' => 'decimal:2',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creador(): BelongsTo
    {
        return $this->belongsTo(User::class, 'creado_por');
    }
}
