<?php

namespace App\Models;

use App\Models\Concerns\RegistraAuditoria;
use Database\Factories\PagoFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Fillable([
    'pedido_id',
    'cliente_id',
    'metodo',
    'moneda',
    'monto',
    'tasa',
    'monto_usd',
    'referencia',
    'banco',
    'telefono_pagante',
    'prueba_path',
    'estado',
    'verificado_por',
    'verificado_el',
    'motivo_rechazo',
    'updated_by',
    'deleted_by',
])]
class Pago extends Model
{
    protected $table = 'pagos';

    /** @use HasFactory<PagoFactory> */
    use HasFactory, RegistraAuditoria, SoftDeletes;

    public const ESTADO_PENDIENTE = 'pendiente';

    public const ESTADO_ENVIADO = 'enviado';

    public const ESTADO_VERIFICADO = 'verificado';

    public const ESTADO_RECHAZADO = 'rechazado';

    public const ESTADO_REEMBOLSADO = 'reembolsado';

    /**
     * Estados disponibles para un pago.
     *
     * @var array<string, string>
     */
    public const ESTADOS = [
        self::ESTADO_PENDIENTE => 'Pendiente',
        self::ESTADO_ENVIADO => 'Enviado',
        self::ESTADO_VERIFICADO => 'Verificado',
        self::ESTADO_RECHAZADO => 'Rechazado',
        self::ESTADO_REEMBOLSADO => 'Reembolsado',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'tasa' => 'decimal:4',
            'monto' => 'decimal:2',
            'monto_usd' => 'decimal:2',
            'verificado_el' => 'datetime',
        ];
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
    public function cliente(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cliente_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function verificadoPor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'verificado_por');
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

    public function isVerificado(): bool
    {
        return $this->estado === self::ESTADO_VERIFICADO;
    }
}
