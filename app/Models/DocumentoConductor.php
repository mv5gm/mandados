<?php

namespace App\Models;

use Database\Factories\DocumentoConductorFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'conductor_id',
    'tipo',
    'path',
    'estado',
    'revision_el',
    'revision_por',
    'notas',
])]
class DocumentoConductor extends Model
{
    protected $table = 'conductores_documentos';

    /** @use HasFactory<DocumentoConductorFactory> */
    use HasFactory;

    public const TIPO_CEDULA_FRENTE = 'cedula_frente';

    public const TIPO_RIF = 'rif';

    public const TIPO_ANTECEDENTES_PENALES = 'antecedentes_penales';

    public const TIPO_LICENCIA = 'licencia';

    public const TIPO_CERTIFICADO_MEDICO = 'certificado_medico';

    public const TIPO_CARNET_CIRCULACION = 'carnet_circulacion';

    public const TIPO_MOTO_ACTUAL = 'moto_actual';

    public const TIPO_SELFIE = 'selfie';

    public const TIPO_REGISTRO_VEHICULO = 'registro_vehiculo';

    public const TIPO_POLIZA_SEGURO = 'poliza_seguro';

    public const TIPO_FOTO_VEHICULO = 'foto_vehiculo';

    public const ESTADO_PENDIENTE = 'pendiente';

    public const ESTADO_APROBADO = 'aprobado';

    public const ESTADO_RECHAZADO = 'rechazado';

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'revision_el' => 'datetime',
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
    public function revisor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'revision_por');
    }
}
