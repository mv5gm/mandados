<?php

namespace App\Models;

use Database\Factories\MetodoPagoFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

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
    'telefono',
    'email',
    'id_billetera',
    'predeterminado',
    'activo',
])]
class MetodoPago extends Model
{
    /** @use HasFactory<MetodoPagoFactory> */
    use HasFactory;

    protected $table = 'metodos_pago';

    public const TIPO_PAGO_MOVIL = 'pago_movil';

    public const TIPO_BINANCE = 'binance';

    public const TIPO_BYBIT = 'bybit';

    public const TIPO_AIRTM = 'airtm';

    public const TIPO_ZINLI = 'zinli';

    public const TIPO_WALLY = 'wally';

    /**
     * Tipos de pago conocidos, tanto de la empresa como de los conductores.
     *
     * @return array<string, string>
     */
    public static function tipos(): array
    {
        return [
            Pedido::PAYMENT_CASH_USD => 'Efectivo USD',
            Pedido::PAYMENT_CASH_VES => 'Efectivo Bs',
            Pedido::PAYMENT_TRANSFER_VES => 'Transferencia Bs',
            Pedido::PAYMENT_ZINLI => 'Zinli',
            Pedido::PAYMENT_ZELLE => 'Zelle',
            Pedido::PAYMENT_BINANCE => 'Binance',
            Pedido::PAYMENT_BYBIT => 'Bybit',
            Pedido::PAYMENT_AIRTM => 'Airtm',
            Pedido::PAYMENT_WALLY => 'Wally',
            self::TIPO_PAGO_MOVIL => 'Pago móvil',
        ];
    }

    public static function nombrePorTipo(string $tipo): string
    {
        return self::tipos()[$tipo] ?? ucfirst(str_replace('_', ' ', $tipo));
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
     * @return BelongsTo<Conductor, $this>
     */
    public function conductor(): BelongsTo
    {
        return $this->belongsTo(Conductor::class, 'conductor_id');
    }

    /**
     * Datos de la cuenta que se muestran al registrar un pago.
     *
     * @return array<int, array{label: string, value: string}>
     */
    public function datosDePago(): array
    {
        $filas = [];

        $agregar = function (string $label, mixed $value) use (&$filas): void {
            if (is_string($value) && trim($value) !== '') {
                $filas[] = ['label' => $label, 'value' => trim($value)];
            }
        };

        if (! $this->es_empresa) {
            $agregar('Banco', $this->banco);
            $agregar('Titular', $this->titular);
            $agregar('Cédula', $this->cedula);
            $agregar('Teléfono', $this->telefono);
            $agregar('Correo', $this->email);
            $agregar('ID de billetera', $this->id_billetera);

            return $filas;
        }

        switch ($this->tipo) {
            case Pedido::PAYMENT_CASH_USD:
            case Pedido::PAYMENT_CASH_VES:
                return [
                    [
                        'label' => 'Recepción',
                        'value' => 'Pago en efectivo al momento de la entrega.',
                    ],
                ];

            case Pedido::PAYMENT_TRANSFER_VES:
                $agregar('Banco', $this->banco);
                $agregar('Titular', $this->titular);
                $agregar('RIF', $this->cedula);
                $agregar('Cuenta', $this->cuenta);
                $agregar('Teléfono', $this->telefono);
                break;

            case Pedido::PAYMENT_ZINLI:
                $agregar('Titular', $this->titular);
                $agregar('Correo / usuario Zinli', $this->email);
                $agregar('Teléfono', $this->telefono);
                break;

            case Pedido::PAYMENT_ZELLE:
                $agregar('Titular', $this->titular);
                $agregar('Correo Zelle', $this->email);
                $agregar('Teléfono', $this->telefono);
                break;

            case Pedido::PAYMENT_BINANCE:
                $agregar('Titular', $this->titular);
                $agregar('ID de billetera / Pay', $this->id_billetera);
                break;

            case Pedido::PAYMENT_BYBIT:
                $agregar('Titular', $this->titular);
                $agregar('ID de billetera / UID', $this->id_billetera);
                break;

            case Pedido::PAYMENT_AIRTM:
                $agregar('Titular', $this->titular);
                $agregar('Correo / usuario Airtm', $this->email);
                break;

            case Pedido::PAYMENT_WALLY:
                $agregar('Titular', $this->titular);
                $agregar('Usuario / teléfono Wally', $this->id_billetera);
                break;

            default:
                $agregar('Banco', $this->banco);
                $agregar('Titular', $this->titular);
                $agregar('Cédula / RIF', $this->cedula);
                $agregar('Cuenta', $this->cuenta);
                $agregar('Teléfono', $this->telefono);
                $agregar('Correo', $this->email);
                $agregar('ID de billetera', $this->id_billetera);
                break;
        }

        return $filas;
    }
}
