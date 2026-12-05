<?php

namespace App\Models;

use Database\Factories\HistorialEstadoPedidoFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['pedido_id', 'estado', 'notes', 'cambiado_por'])]
class HistorialEstadoPedido extends Model
{
    protected $table = 'historial_pedidos';

    /** @use HasFactory<HistorialEstadoPedidoFactory> */
    use HasFactory;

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
    public function cambiadoPor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cambiado_por');
    }
}
