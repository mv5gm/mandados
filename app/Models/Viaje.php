<?php

namespace App\Models;

use App\Models\Concerns\RegistraAuditoria;
use Database\Factories\ViajeFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Fillable([
    'code',
    'conductor_id',
    'tipo_servicio',
    'estado',
    'fecha_agendada',
    'hora_corte',
    'asignado_el',
    'completado_el',
    'created_by',
    'updated_by',
    'deleted_by',
])]
class Viaje extends Model
{
    protected $table = 'viajes';

    /** @use HasFactory<ViajeFactory> */
    use HasFactory, RegistraAuditoria, SoftDeletes;

    public const ESTADO_ABIERTO = 'abierto';

    public const ESTADO_ASIGNADO = 'asignado';

    public const ESTADO_EN_PROGRESO = 'en_progreso';

    public const ESTADO_COMPLETADO = 'completado';

    public const ESTADO_CANCELADO = 'cancelado';

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'fecha_agendada' => 'date',
            'hora_corte' => 'datetime',
            'asignado_el' => 'datetime',
            'completado_el' => 'datetime',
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
     * @return HasMany<Pedido, $this>
     */
    public function pedidos(): HasMany
    {
        return $this->hasMany(Pedido::class, 'viaje_id');
    }
}
