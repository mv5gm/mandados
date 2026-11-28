<?php

namespace App\Models;

use Database\Factories\TransaccionBilleteraFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'conductor_id',
    'pedido_id',
    'tipo',
    'monto',
    'saldo_final',
    'descripcion',
    'creado_por',
])]
class TransaccionBilletera extends Model
{
    protected $table = 'transacciones_billetera';

    /** @use HasFactory<TransaccionBilleteraFactory> */
    use HasFactory;

    public const TIPO_INGRESO = 'ingreso';

    public const TIPO_COMISION = 'comision';

    public const TIPO_DEPOSITO_PREPAGO = 'deposito_prepayado';

    public const TIPO_PAGO = 'pago';

    public const TIPO_AJUSTE = 'ajuste';

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'monto' => 'decimal:2',
            'saldo_final' => 'decimal:2',
        ];
    }

    /**
     * @return BelongsTo<Conductor, $this>
     */
    public function conductor(): BelongsTo
    {
        return $this->belongsTo(Conductor::class, 'conductor_id');
    }

    /**
     * @return BelongsTo<Pedido, $this>
     */
    public function pedido(): BelongsTo
    {
        return $this->belongsTo(Pedido::class, 'pedido_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creadoPor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'creado_por');
    }
}
