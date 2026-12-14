<?php

namespace App\Models;

use App\Support\ArchivosFotos;
use Database\Factories\DocumentoPedidoFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['pedido_id', 'tipo', 'ruta', 'path', 'estado', 'subido_por'])]
class DocumentoPedido extends Model
{
    protected $table = 'documentos_pedidos';

    /** @use HasFactory<DocumentoPedidoFactory> */
    use HasFactory;

    public const TIPO_CEDULA_CLIENTE = 'cedula_cliente';

    public const TIPO_CARTA_AUTORIZACION = 'carta_autorizacion';

    public const TIPO_CARTA_MANUSCRITA = 'carta_manuscrita';

    public const TIPO_FACTURA = 'factura';

    public const TIPO_PICKUP_PHOTO = 'foto_recogida';

    public const ESTADO_PENDIENTE = 'pendiente';

    public const ESTADO_APROBADO = 'aprobado';

    public const ESTADO_RECHAZADO = 'rechazado';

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
    public function subidoPor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'subido_por');
    }

    /**
     * URL pública del archivo.
     * Soporta las fotos nuevas en public/uploads y las antiguas en public/pedidos
     * (esa carpeta chocaba con la ruta /pedidos en servidores como Nginx).
     */
    public function urlPublica(): ?string
    {
        return ArchivosFotos::url($this->path ?? $this->ruta);
    }
}
