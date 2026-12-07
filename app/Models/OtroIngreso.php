<?php

namespace App\Models;

use Database\Factories\OtroIngresoFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'fecha',
    'concepto',
    'monto',
    'moneda',
    'tasa',
    'monto_usd',
    'referencia',
    'notas',
    'creado_por',
])]
class OtroIngreso extends Model
{
    protected $table = 'otros_ingresos';

    /** @use HasFactory<OtroIngresoFactory> */
    use HasFactory;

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
