<?php

namespace App\Models;

use App\Models\Concerns\RegistraAuditoria;
use Database\Factories\MetodoPagoFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Fillable([
    'nombre',
    'tipo',
    'moneda',
    'es_empresa',
    'conductor_id',
    'referencia_requerida',
    'banco',
    'titular',
    'cedula',
    'cuenta',
    'tipo_cuenta',
    'telefono',
    'email',
    'id_billetera',
    'predeterminado',
    'activo',
    'created_by',
    'updated_by',
    'deleted_by',
])]
class MetodoPago extends Model
{
    /** @use HasFactory<MetodoPagoFactory> */
    use HasFactory, RegistraAuditoria, SoftDeletes;

    protected $table = 'metodos_pago';

    public const TIPO_PAGO_MOVIL = 'pago_movil';

    public const TIPO_BINANCE = 'binance';

    public const TIPO_BYBIT = 'bybit';

    public const TIPO_AIRTM = 'airtm';

    public const TIPO_ZINLI = 'zinli';

    public const TIPO_PAYPAL = 'paypal';

    public const TIPO_WALLY = 'wally';

    /**
     * Tipos de pago configurados, tanto de la empresa como de los conductores.
     *
     * @return array<string, string>
     */
    public static function tipos(): array
    {
        return TipoMetodoPago::query()
            ->ordenado()
            ->pluck('nombre', 'codigo')
            ->all();
    }

    public static function nombrePorTipo(string $tipo): string
    {
        $nombre = TipoMetodoPago::query()
            ->where('codigo', $tipo)
            ->value('nombre');

        return is_string($nombre)
            ? $nombre
            : ucfirst(str_replace('_', ' ', $tipo));
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'es_empresa' => 'boolean',
            'referencia_requerida' => 'boolean',
            'predeterminado' => 'boolean',
            'activo' => 'boolean',
        ];
    }

    /**
     * @param  Builder<MetodoPago>  $query
     */
    public function scopeEmpresa(Builder $query): void
    {
        $query->where('es_empresa', true);
    }

    /**
     * @param  Builder<MetodoPago>  $query
     */
    public function scopeConductores(Builder $query): void
    {
        $query->where('es_empresa', false);
    }

    /**
     * @param  Builder<MetodoPago>  $query
     */
    public function scopeActivo(Builder $query): void
    {
        $query->where('activo', true);
    }

    /**
     * Configuración del tipo de método de pago (moneda y referencia).
     *
     * @return BelongsTo<TipoMetodoPago, $this>
     */
    public function tipoMetodoPago(): BelongsTo
    {
        return $this->belongsTo(TipoMetodoPago::class, 'tipo', 'codigo');
    }

    /**
     * @return BelongsTo<Conductor, $this>
     */
    public function conductor(): BelongsTo
    {
        return $this->belongsTo(Conductor::class, 'conductor_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creadoPor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function actualizadoPor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function eliminadoPor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'deleted_by');
    }

    /**
     * Datos de la cuenta que se muestran al registrar un pago.
     *
     * @return array<int, array{label: string, value: string}>
     */
    public function datosDePago(): array
    {
        if ($this->es_empresa && $this->tipo === Pedido::PAYMENT_CASH_USD) {
            return [
                [
                    'label' => 'Recepción',
                    'value' => 'Pago en efectivo al momento de la entrega.',
                ],
            ];
        }

        if ($this->es_empresa && $this->tipo === Pedido::PAYMENT_CASH_VES) {
            return [
                [
                    'label' => 'Recepción',
                    'value' => 'Pago en efectivo al momento de la entrega.',
                ],
            ];
        }

        $campos = $this->tipoMetodoPago?->campos
            ?? TipoMetodoPago::camposPorTipo()[$this->tipo]
            ?? [];

        $filas = [];

        foreach ($campos as $campo) {
            $clave = $campo['clave'] ?? null;

            if (! is_string($clave) || $clave === '') {
                continue;
            }

            $valor = $this->getAttribute($clave);

            if (is_string($valor) && trim($valor) !== '') {
                $filas[] = [
                    'label' => $campo['etiqueta'] ?? $clave,
                    'value' => trim($valor),
                ];
            }
        }

        return $filas;
    }
}
