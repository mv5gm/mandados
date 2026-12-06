<?php

namespace App\Models;

use Database\Factories\ConductorFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

#[Fillable([
    'usuario_id',
    'direccion',
    'nombre_contacto_emergencia',
    'telefono_contacto_emergencia',
    'marca',
    'modelo',
    'anio',
    'color',
    'placa',
    'peso_maximo_kg',
    'estatus',
    'aprobado_el',
    'aprobado_por',
    'motivo_rechazo',
    'disponible',
    'ultima_asignacion_el',
    'calificacion_promedio',
    'cantidad_calificaciones',
])]
class Conductor extends Model
{
    protected $table = 'conductores';

    /** @use HasFactory<ConductorFactory> */
    use HasFactory;

    public const ESTATUS_PENDIENTE = 'pendiente';

    public const ESTATUS_APROBADO = 'aprobado';

    public const ESTATUS_RECHAZADO = 'rechazado';

    public const ESTATUS_SUSPENDIDO = 'suspendido';

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'anio' => 'integer',
            'peso_maximo_kg' => 'integer',
            'aprobado_el' => 'datetime',
            'disponible' => 'boolean',
            'ultima_asignacion_el' => 'datetime',
            'calificacion_promedio' => 'decimal:2',
            'cantidad_calificaciones' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'usuario_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function aprobadoPor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'aprobado_por');
    }

    /**
     * @return HasMany<DocumentoConductor, $this>
     */
    public function documentos(): HasMany
    {
        return $this->hasMany(DocumentoConductor::class, 'conductor_id');
    }

    /**
     * @return HasMany<MetodoPago, $this>
     */
    public function metodosPago(): HasMany
    {
        return $this->hasMany(MetodoPago::class, 'conductor_id')
            ->where('es_empresa', false);
    }

    /**
     * @return HasOne<BilleteraConductor, $this>
     */
    public function billetera(): HasOne
    {
        return $this->hasOne(BilleteraConductor::class, 'conductor_id');
    }

    /**
     * @return HasMany<Viaje, $this>
     */
    public function viajes(): HasMany
    {
        return $this->hasMany(Viaje::class, 'conductor_id');
    }

    /**
     * @return HasMany<CalificacionPedido, $this>
     */
    public function calificaciones(): HasMany
    {
        return $this->hasMany(CalificacionPedido::class, 'conductor_id');
    }

    /**
     * @return HasMany<TransaccionBilletera, $this>
     */
    public function transacciones(): HasMany
    {
        return $this->hasMany(TransaccionBilletera::class, 'conductor_id');
    }

    /**
     * @param  Builder<Conductor>  $query
     */
    public function scopeAprobados(Builder $query): void
    {
        $query->where('estatus', self::ESTATUS_APROBADO);
    }

    /**
     * @param  Builder<Conductor>  $query
     */
    public function scopeDisponiblesParaAsignacion(Builder $query): void
    {
        $query->aprobados()->where('disponible', true);
    }

    public function isAprobado(): bool
    {
        return $this->estatus === self::ESTATUS_APROBADO;
    }
}
